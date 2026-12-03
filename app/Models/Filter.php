<?php

namespace App\Models;

/** A colour filter: six adjustment values the app applies to a photo (no file). */
class Filter extends BaseItem
{
    public static bool $sortable = true;

    protected static string $categoryModel = FilterCategory::class;
    protected $casts = [
        'status' => 'boolean', 'is_paid' => 'boolean', 'sort_order' => 'integer',
        'saturation' => 'float', 'brightness' => 'float', 'contrast' => 'float',
        'red' => 'float', 'green' => 'float', 'blue' => 'float',
    ];

    /**
     * Every adjustment with its form range and neutral value. Brightness is an additive
     * offset on the 0–255 scale (the old app's data sits around −25…25); the others are
     * multipliers where 1 = unchanged.
     */
    public const ADJUSTMENTS = [
        'saturation' => ['label' => 'Saturation', 'min' => 0,    'max' => 3,   'step' => 0.01, 'default' => 1],
        'brightness' => ['label' => 'Brightness', 'min' => -255, 'max' => 255, 'step' => 1,    'default' => 0],
        'contrast'   => ['label' => 'Contrast',   'min' => 0,    'max' => 3,   'step' => 0.01, 'default' => 1],
        'red'        => ['label' => 'Red',        'min' => 0,    'max' => 3,   'step' => 0.01, 'default' => 1],
        'green'      => ['label' => 'Green',      'min' => 0,    'max' => 3,   'step' => 0.01, 'default' => 1],
        'blue'       => ['label' => 'Blue',       'min' => 0,    'max' => 3,   'step' => 0.01, 'default' => 1],
    ];

    /**
     * SVG feColorMatrix "values" for an approximate admin preview:
     * saturation → contrast → brightness → per-channel gain.
     * Kept in sync with the JS copy in modules/filter/form.blade.php.
     */
    public function colorMatrix(): string
    {
        return static::matrixFor(
            (float) $this->saturation, (float) $this->brightness, (float) $this->contrast,
            (float) $this->red, (float) $this->green, (float) $this->blue,
        );
    }

    public static function matrixFor(float $s, float $b, float $c, float $r, float $g, float $bl): string
    {
        [$lr, $lg, $lb] = [0.2126, 0.7152, 0.0722];
        $sat = [
            [$lr * (1 - $s) + $s, $lg * (1 - $s),      $lb * (1 - $s)],
            [$lr * (1 - $s),      $lg * (1 - $s) + $s, $lb * (1 - $s)],
            [$lr * (1 - $s),      $lg * (1 - $s),      $lb * (1 - $s) + $s],
        ];
        $offset = (1 - $c) / 2 + $b / 255;
        $rows   = [];
        foreach ([$r, $g, $bl] as $i => $k) {
            $rows[] = [$k * $c * $sat[$i][0], $k * $c * $sat[$i][1], $k * $c * $sat[$i][2], 0, $k * $offset];
        }
        $rows[] = [0, 0, 0, 1, 0];

        return implode(' ', array_map(fn ($v) => round($v, 4), array_merge(...$rows)));
    }

    public function toApiArray(): array
    {
        $data = [
            'id'          => $this->id,
            'category_id' => $this->category_id,
            'name'        => $this->name,
            'is_paid'     => $this->is_paid,
        ];
        foreach (array_keys(self::ADJUSTMENTS) as $key) {
            $data[$key] = (float) $this->{$key};
        }

        return $data;
    }
}
