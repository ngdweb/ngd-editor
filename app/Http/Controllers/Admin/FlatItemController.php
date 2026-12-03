<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ListsRecords;
use App\Http\Controllers\Admin\Concerns\ReordersItems;
use App\Http\Controllers\Controller;
use App\Models\FlatItem;
use App\Models\MobileApp;
use App\Support\Media;
use App\Support\ModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * List / create / edit / delete / toggle for a FLAT module (no categories — Font, Doodle).
 * Same screens and look as the other modules; which apps get an item is chosen from the
 * App form (Apps → Edit app → Categories popup).
 */
abstract class FlatItemController extends Controller
{
    use ListsRecords;
    use ReordersItems;

    protected string $module;

    /** Own columns matched by the search box (#id is always searched). */
    protected array $searchColumns = ['name'];

    /** Boolean columns that can be flipped from the list page. */
    protected array $toggleable = ['status', 'is_paid'];

    abstract protected function rules(Request $request, ?FlatItem $item): array;

    /** Copy the validated request onto the model (handling uploads) and save it. */
    abstract protected function persist(Request $request, FlatItem $item): void;

    protected function cfg(): array
    {
        return ModuleRegistry::get($this->module);
    }

    protected function model(): string
    {
        return $this->cfg()['item_model'];
    }

    protected function render(string $view, array $data = []): View
    {
        return view("modules.{$this->module}.{$view}", $data + ['cfg' => $this->cfg(), 'module' => $this->module]);
    }

    protected function indexRoute(): string
    {
        return "{$this->module}.items.index";
    }

    public function index(Request $request): View
    {
        // Sortable modules: manual drag order; the rest: newest added / most recently edited first.
        $query = $this->model()::query()->with('apps:id,app_name,package_name')->ordered();

        if (($s = $this->searchTerm($request)) !== '') {
            $query->where(function ($w) use ($s) {
                foreach ($this->searchColumns as $col) {
                    $w->orWhere($col, 'like', "%{$s}%");
                }
                if (ctype_digit($s)) {
                    $w->orWhere('id', (int) $s);
                }
            });
        }
        if ($request->filled('app_id')) {
            $query->whereHas('apps', fn ($a) => $a->where('apps.id', $request->integer('app_id')));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->boolean('status'));
        }

        return $this->render('index', [
            'items'      => $query->paginate($this->perPage($request))->withQueryString(),
            'apps'       => MobileApp::orderBy('app_name')->get(),
            'categories' => null, // flat module → no category filter
        ]);
    }

    public function create(): View
    {
        $model = $this->model();

        return $this->render('form', ['item' => new $model(['status' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate($this->rules($request, null), $this->messages());
        $model = $this->model();
        $this->persist($request, new $model());

        return redirect()->route($this->indexRoute())
            ->with('success', $this->cfg()['item_singular'] . ' added. Choose which apps get it from Apps → Edit app → Categories.');
    }

    public function edit(int $id): View
    {
        return $this->render('form', ['item' => $this->model()::with('apps')->findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $item = $this->model()::findOrFail($id);
        $request->validate($this->rules($request, $item), $this->messages());
        $this->persist($request, $item);

        return redirect()->route($this->indexRoute())->with('success', $this->cfg()['item_singular'] . ' updated successfully.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $item = $this->model()::findOrFail($id);
        $item->apps()->detach();                       // no app keeps a link to a deleted item
        foreach ($item->allFileRelPaths() as $rel) {
            Media::delete($rel);
        }
        $item->delete();

        return redirect()->back()->with('success', $this->cfg()['item_singular'] . ' deleted successfully.');
    }

    public function toggle(Request $request, int $id): JsonResponse
    {
        $field = $request->input('field', 'status');
        abort_unless(in_array($field, $this->toggleable, true), 422);

        $item = $this->model()::findOrFail($id);
        $item->{$field} = !$item->{$field};
        $item->save();

        return response()->json(['success' => true, 'value' => (bool) $item->{$field}]);
    }

    /** Upload fields that must be .webp — a clear message is added for each. */
    protected function imageFields(): array
    {
        return [];
    }

    protected function messages(): array
    {
        $messages = [];
        foreach ($this->imageFields() as $field) {
            $messages["{$field}.mimes"] = 'Only .webp images are allowed.';
            $messages["{$field}.image"] = 'Only .webp images are allowed.';
        }

        return $messages;
    }

    /** Validation rule for a required-on-create / optional-on-edit upload. */
    protected function fileRule(?FlatItem $item, string $rule): string
    {
        return ($item ? 'nullable' : 'required') . '|' . $rule;
    }

    /** Store a new upload for a file column, deleting the file it replaces. */
    protected function putFile(Request $request, FlatItem $item, string $input, string $column): void
    {
        if (!$request->hasFile($input)) {
            return;
        }
        $oldName = $item->exists ? $item->getOriginal($column) : null;
        $oldRel  = $oldName ? $item->fileRelPath($column, $oldName) : null;
        $sub     = $item->fileFields()[$column] ?? '';

        $item->{$column} = Media::store($request->file($input), $this->module . ($sub !== '' ? '/' . $sub : ''));
        Media::delete($oldRel);
    }
}
