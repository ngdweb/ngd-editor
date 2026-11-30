<?php

namespace App\Models;

/** One sticker pack per category: an ordered list of sticker image filenames. */
class Sticker extends GalleryItem
{
    protected static string $categoryModel = StickerCategory::class;
}
