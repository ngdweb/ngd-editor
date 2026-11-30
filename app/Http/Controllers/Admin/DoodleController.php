<?php

namespace App\Http\Controllers\Admin;

use App\Models\Doodle;
use App\Models\FlatItem;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Doodles (flat, as in AI-collage-maker): a brush image of type "line" or "image", Free/Paid. */
class DoodleController extends FlatItemController
{
    protected string $module = 'doodle';

    protected array $searchColumns = ['name', 'doodle_type'];

    protected function rules(Request $request, ?FlatItem $item): array
    {
        return [
            'name'        => 'required|string|max:150',
            'doodle_type' => ['required', Rule::in(array_keys(Doodle::TYPES))],
            'image'       => $this->fileRule($item, 'image|mimes:webp|max:10240'),
            'is_paid'     => 'nullable|boolean',
            'status'      => 'nullable|boolean',
        ];
    }

    protected function imageFields(): array
    {
        return ['image'];
    }

    protected function persist(Request $request, FlatItem $item): void
    {
        $item->name        = trim($request->input('name'));
        $item->doodle_type = $request->input('doodle_type');
        $item->is_paid     = $request->boolean('is_paid');
        $item->status      = $request->boolean('status');
        $this->putFile($request, $item, 'image', 'image'); // upload/doodle/images/{file}
        $item->save();
    }
}
