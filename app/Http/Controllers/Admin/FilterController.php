<?php

namespace App\Http\Controllers\Admin;

use App\Models\BaseItem;
use App\Models\Filter;
use App\Models\FilterCategory;
use App\Models\MobileApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Filters (from AI-collage-maker): six colour-adjustment values plus Free/Paid.
 * Also imports the old app's CSV (Category, Filter Name, Saturation, Brightness,
 * Contrast, Red, Green, Blue, Type) so hundreds of filters can be loaded at once.
 */
class FilterController extends BaseItemController
{
    protected string $module = 'filter';

    protected array $searchColumns = ['name'];

    protected array $toggleable = ['status', 'is_paid'];

    protected function rules(Request $request, ?BaseItem $item): array
    {
        $rules = [
            'category_id' => 'required|exists:' . $this->categoryTable() . ',id',
            'name'        => 'required|string|max:150',
            'is_paid'     => 'nullable|boolean',
            'status'      => 'nullable|boolean',
        ];
        foreach (Filter::ADJUSTMENTS as $key => $a) {
            $rules[$key] = "required|numeric|between:{$a['min']},{$a['max']}";
        }

        return $rules;
    }

    protected function persist(Request $request, BaseItem $item): void
    {
        $item->category_id = $request->integer('category_id');
        $item->name        = trim($request->input('name'));
        foreach (array_keys(Filter::ADJUSTMENTS) as $key) {
            $item->{$key} = (float) $request->input($key);
        }
        $item->is_paid = $request->boolean('is_paid');
        $item->status  = $request->boolean('status');
        $item->save();
    }

    // ── CSV import ──────────────────────────────────────────────────────────

    public function import(): View
    {
        return $this->render('import', ['apps' => MobileApp::orderBy('app_name')->get()]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $request->validate([
            'app_ids'   => 'required|array|min:1',
            'app_ids.*' => 'integer|exists:apps,id',
            'csv'       => 'required|file|extensions:csv,txt|max:5120',
        ], [
            'app_ids.required' => 'Please select at least one app.',
            'app_ids.min'      => 'Please select at least one app.',
            'csv.required'     => 'Please choose a CSV file.',
            'csv.extensions'   => 'Only .csv files are allowed.',
        ]);

        $rows   = $this->readCsv($request->file('csv')->getRealPath());
        $appIds = array_map('intval', $request->input('app_ids'));
        $stats  = ['new' => 0, 'updated' => 0, 'skipped' => 0, 'new_categories' => 0];
        $cache  = [];

        DB::transaction(function () use ($rows, $appIds, &$stats, &$cache) {
            foreach ($rows as $row) {
                $values = $this->rowValues($row);
                if ($values === null) {
                    $stats['skipped']++;
                    continue;
                }
                $category = $cache[$row['category']] ??= $this->categoryFor($row['category'], $appIds, $stats);

                // Re-importing the same file updates the values instead of duplicating filters.
                $filter = Filter::updateOrCreate(
                    ['category_id' => $category->id, 'name' => $row['name']],
                    $values + ['is_paid' => $row['paid'], 'status' => true],
                );
                $filter->wasRecentlyCreated ? $stats['new']++ : $stats['updated']++;
            }
        });

        $total = $stats['new'] + $stats['updated'];
        $msg   = "Imported {$total} filters ({$stats['new']} new, {$stats['updated']} updated) into " . count($cache) . ' categories'
            . ($stats['new_categories'] ? " ({$stats['new_categories']} new — add their images from Categories)" : '')
            . ($stats['skipped'] ? ". {$stats['skipped']} rows skipped (empty name or out-of-range value)." : '.');

        return redirect()->route($this->indexRoute())->with('success', $msg);
    }

    /**
     * Parse the CSV into rows keyed by meaning. Columns are matched by header name
     * (case/space-insensitive), so column order does not matter.
     *
     * @return array<int, array{category: string, name: string, paid: bool, raw: array<string, string>}>
     */
    private function readCsv(string $path): array
    {
        $fh     = fopen($path, 'r');
        $header = $fh ? fgetcsv($fh) : false;
        if (!$header || $header === [null]) {
            throw ValidationException::withMessages(['csv' => 'The CSV file is empty.']);
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]); // strip UTF-8 BOM
        $cols      = [];
        foreach ($header as $i => $h) {
            $cols[preg_replace('/[^a-z]/', '', strtolower((string) $h))] ??= $i;
        }
        $pick = function (array $names) use ($cols) {
            foreach ($names as $n) {
                if (isset($cols[$n])) {
                    return $cols[$n];
                }
            }

            return null;
        };

        $map = [
            'category' => $pick(['category', 'categoryname']),
            'name'     => $pick(['filtername', 'name', 'filter']),
            'type'     => $pick(['type', 'ispaid', 'paid']), // optional → Free
        ];
        foreach (array_keys(Filter::ADJUSTMENTS) as $key) {
            $map[$key] = $pick([$key]);
        }
        $missing = [];
        foreach ($map as $key => $index) {
            if ($index === null && $key !== 'type') {
                $missing[] = $key;
            }
        }
        if ($missing) {
            fclose($fh);
            throw ValidationException::withMessages(['csv' => 'Missing column(s): ' . implode(', ', $missing)
                . '. Expected: Category, Filter Name, Saturation, Brightness, Contrast, Red, Green, Blue, Type.']);
        }

        $rows = [];
        while (($line = fgetcsv($fh)) !== false) {
            $get = fn (string $k) => $map[$k] === null ? '' : trim((string) ($line[$map[$k]] ?? ''));
            if (trim(implode('', array_map('strval', $line))) === '') {
                continue; // blank line
            }
            $raw = [];
            foreach (array_keys(Filter::ADJUSTMENTS) as $key) {
                $raw[$key] = $get($key);
            }
            $rows[] = [
                'category' => mb_substr($get('category'), 0, 150),
                'name'     => mb_substr($get('name'), 0, 150),
                'paid'     => in_array(strtolower($get('type')), ['pro', 'paid', '1', 'true', 'yes'], true),
                'raw'      => $raw,
            ];
        }
        fclose($fh);

        if (!$rows) {
            throw ValidationException::withMessages(['csv' => 'The CSV file has no data rows.']);
        }

        return $rows;
    }

    /** Validated adjustment values for a row (blank → neutral default), or null to skip it. */
    private function rowValues(array $row): ?array
    {
        if ($row['category'] === '' || $row['name'] === '') {
            return null;
        }
        $values = [];
        foreach (Filter::ADJUSTMENTS as $key => $a) {
            $v = $row['raw'][$key];
            if ($v === '') {
                $values[$key] = (float) $a['default'];
                continue;
            }
            if (!is_numeric($v) || (float) $v < $a['min'] || (float) $v > $a['max']) {
                return null;
            }
            $values[$key] = (float) $v;
        }

        return $values;
    }

    /**
     * The category a row belongs to: an existing one with that name in one of the
     * chosen apps, else a new one (no image yet). It is then linked to every chosen app
     * that doesn't already have its own category with that name.
     */
    private function categoryFor(string $name, array $appIds, array &$stats): FilterCategory
    {
        $category = FilterCategory::where('name', $name)
            ->whereHas('apps', fn ($a) => $a->whereIn('apps.id', $appIds))
            ->with('apps:id')->first();

        $linked = [];
        if ($category) {
            $linked = $category->apps->pluck('id')->all();
        } else {
            $category = FilterCategory::create(['name' => $name, 'status' => true]);
            $stats['new_categories']++;
        }

        foreach (array_diff($appIds, $linked) as $appId) {
            $taken = FilterCategory::where('name', $name)->whereKeyNot($category->id)
                ->whereHas('apps', fn ($a) => $a->where('apps.id', $appId))->exists();
            if (!$taken) {
                $category->apps()->attach($appId);
            }
        }

        return $category;
    }
}
