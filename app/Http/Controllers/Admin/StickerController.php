<?php

namespace App\Http\Controllers\Admin;

/**
 * Stickers (from AI-collage-maker): each category is one sticker pack holding an
 * ordered list of sticker images — added many at once, drag to reorder. Whether the
 * pack is Free or Paid is set on the category (see 'category_paid' in the registry).
 */
class StickerController extends GalleryController
{
    protected string $module = 'sticker';
    protected string $noun   = 'sticker';
}
