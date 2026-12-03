<?php

namespace App\Models;

/** A font (flat — no category, as in AI-collage-maker): .ttf/.otf file, optional preview, Free/Paid. */
class Font extends FlatItem
{
    public static bool $sortable = true;

    protected $casts = ['status' => 'boolean', 'is_paid' => 'boolean', 'sort_order' => 'integer'];

    /** Accepted font file extensions. */
    public const EXTENSIONS = ['ttf', 'otf'];

    public function fileFields(): array
    {
        // upload/font/files/{font file}   and   upload/font/previews/{preview image}
        return ['file' => 'files', 'preview' => 'previews'];
    }

    public function thumbUrl(): ?string
    {
        return $this->fileUrl('preview');
    }

    public function toApiArray(): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'is_paid'     => $this->is_paid,
            'preview_url' => $this->fileUrl('preview'),
            'font_url'    => $this->fileUrl('file'),
        ];
    }
}
