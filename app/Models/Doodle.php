<?php

namespace App\Models;

/** A doodle brush (flat — no category, as in AI-collage-maker): "line" or "image" type, Free/Paid. */
class Doodle extends FlatItem
{
    public static bool $sortable = true;

    protected $casts = ['status' => 'boolean', 'is_paid' => 'boolean', 'sort_order' => 'integer'];

    /** "line" = a stroke brush, "image" = a stamp brush (same values as the old app). */
    public const TYPES = ['line' => 'Line', 'image' => 'Image'];

    public function fileFields(): array
    {
        // upload/doodle/images/{file}
        return ['image' => 'images'];
    }

    public function thumbUrl(): ?string
    {
        return $this->fileUrl('image');
    }

    public function toApiArray(): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'doodle_type' => $this->doodle_type,
            'is_paid'     => $this->is_paid,
            'image_url'   => $this->fileUrl('image'),
        ];
    }
}
