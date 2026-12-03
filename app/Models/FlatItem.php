<?php

namespace App\Models;

use App\Support\Media;
use App\Support\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * An item of a FLAT module (no categories — Font, Doodle, as in AI-collage-maker).
 * Apps pick these items directly; the links use the same app_category pivot as
 * categories (category_type = this model), so the App form and API treat them alike.
 * Files live in "upload/{module}/{sub-folder}/{name}" (no category folder).
 */
abstract class FlatItem extends Model
{
    protected $guarded = ['id'];

    /** Items of a "sortable" module carry a manual sort_order set by drag in the list. */
    public static bool $sortable = false;

    /** The apps that get this item. */
    public function apps(): MorphToMany
    {
        return $this->morphToMany(MobileApp::class, 'category', 'app_category', 'category_id', 'app_id')
            ->withTimestamps();
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', true);
    }

    /**
     * List / API order. Sortable modules follow the manual sort_order (new items, 0,
     * show first); the rest fall back to newest-added / most-recently-edited first.
     */
    public function scopeOrdered(Builder $q): Builder
    {
        return static::$sortable
            ? $q->orderBy('sort_order')->orderByDesc('id')
            : $q->orderByDesc('updated_at')->orderByDesc('id');
    }

    abstract public function toApiArray(): array;

    /** Small image shown in lists and in the App form picker. */
    abstract public function thumbUrl(): ?string;

    /** Columns that hold a stored filename, mapped to their sub-folder. */
    public function fileFields(): array
    {
        return [];
    }

    public function moduleKey(): string
    {
        return ModuleRegistry::moduleFor(static::class) ?? '';
    }

    /** Public-relative path for a file column, e.g. "upload/font/files/Pacifico.ttf". */
    public function fileRelPath(string $column, ?string $name = null): ?string
    {
        $name ??= $this->{$column};
        if (!$name) {
            return null;
        }
        $sub = $this->fileFields()[$column] ?? '';

        return 'upload/' . $this->moduleKey() . ($sub !== '' ? '/' . $sub : '') . '/' . $name;
    }

    public function fileUrl(string $column): ?string
    {
        return Media::url($this->fileRelPath($column));
    }

    /** Every existing file's public-relative path (for deletion). */
    public function allFileRelPaths(): array
    {
        return array_values(array_filter(array_map(fn ($c) => $this->fileRelPath($c), array_keys($this->fileFields()))));
    }
}
