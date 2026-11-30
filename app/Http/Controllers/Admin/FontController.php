<?php

namespace App\Http\Controllers\Admin;

use App\Models\FlatItem;
use App\Models\Font;
use Illuminate\Http\Request;

/** Fonts (flat, as in AI-collage-maker): name, .ttf/.otf file, optional preview image, Free/Paid. */
class FontController extends FlatItemController
{
    protected string $module = 'font';

    protected function rules(Request $request, ?FlatItem $item): array
    {
        return [
            'name'    => 'required|string|max:150',
            'file'    => $this->fileRule($item, 'file|extensions:' . implode(',', Font::EXTENSIONS) . '|max:20480'),
            'preview' => 'nullable|image|mimes:webp|max:5120',
            'is_paid' => 'nullable|boolean',
            'status'  => 'nullable|boolean',
        ];
    }

    protected function imageFields(): array
    {
        return ['preview'];
    }

    protected function messages(): array
    {
        return parent::messages() + [
            'file.required'   => 'Please upload a font file (.ttf or .otf).',
            'file.extensions' => 'Only .ttf or .otf font files are allowed.',
        ];
    }

    protected function persist(Request $request, FlatItem $item): void
    {
        $item->name    = trim($request->input('name'));
        $item->is_paid = $request->boolean('is_paid');
        $item->status  = $request->boolean('status');
        // upload/font/files/{font}   and   upload/font/previews/{image}
        $this->putFile($request, $item, 'file', 'file');
        $this->putFile($request, $item, 'preview', 'preview');
        $item->save();
    }
}
