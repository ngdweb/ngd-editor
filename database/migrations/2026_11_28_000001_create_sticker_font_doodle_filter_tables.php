<?php

use App\Support\Schemas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sticker, Font, Doodle and Filter modules (ported from AI-collage-maker).
 * Sticker and Filter have categories like every other module; Font and Doodle are
 * flat lists (as in the original app) linked to apps directly.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Sticker (gallery: one sticker pack per category, many images) ──
        // The pack is Free or Paid as a whole, so the flag lives on the category.
        Schema::create('sticker_categories', fn (Blueprint $t) => Schemas::category($t, paid: true));
        Schema::create('stickers', function (Blueprint $t) {
            Schemas::itemBase($t, 'sticker_categories');
            $t->json('images');
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->unique('category_id');
        });

        // Font and Doodle are FLAT lists — no categories, exactly like AI-collage-maker.
        // Apps pick fonts/doodles directly; the links live in the same app_category pivot
        // (category_type = the Font/Doodle model), so no extra link table is needed.

        // ── Font (.ttf / .otf file + optional preview image) ──────────────
        Schema::create('fonts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('file');
            $t->string('preview')->nullable();
            $t->boolean('is_paid')->default(false);
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->index('name');
        });

        // ── Doodle (a brush: "line" or "image" type, with its image) ──────
        Schema::create('doodles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('doodle_type', 10)->default('image');
            $t->string('image');
            $t->boolean('is_paid')->default(false);
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->index('name');
        });

        // ── Filter (colour adjustment values, no file) ────────────────────
        Schema::create('filter_categories', fn (Blueprint $t) => Schemas::category($t));
        Schema::create('filters', function (Blueprint $t) {
            Schemas::itemBase($t, 'filter_categories');
            $t->string('name', 150);
            $t->double('saturation')->default(1);
            $t->double('brightness')->default(0);
            $t->double('contrast')->default(1);
            $t->double('red')->default(1);
            $t->double('green')->default(1);
            $t->double('blue')->default(1);
            $t->boolean('is_paid')->default(false);
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->index(['category_id', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['filters', 'filter_categories', 'doodles', 'fonts', 'stickers', 'sticker_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
