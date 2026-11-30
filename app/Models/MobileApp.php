<?php

namespace App\Models;

use App\Support\ModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class MobileApp extends Model
{
    protected $table = 'apps';

    protected $fillable = ['app_name', 'package_name', 'platform', 'status'];

    protected $casts = ['status' => 'boolean'];

    /**
     * What this app gets in ONE module — its categories, or for flat modules (Font, Doodle)
     * its items — through the same app_category pivot the API reads.
     */
    public function categoriesOf(string $module): MorphToMany
    {
        return $this->morphedByMany(ModuleRegistry::linkModel($module), 'category', 'app_category', 'app_id', 'category_id')
            ->withTimestamps();
    }
}
