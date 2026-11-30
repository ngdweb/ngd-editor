<?php

namespace App\Models;

class FilterCategory extends BaseCategory
{
    protected $table = 'filter_categories';

    protected static string $itemModel = Filter::class;
}
