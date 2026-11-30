<?php

namespace App\Models;

class StickerCategory extends BaseCategory
{
    protected $table = 'sticker_categories';

    protected static string $itemModel = Sticker::class;
}
