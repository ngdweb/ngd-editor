<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the manual "sort_order" to the item tables that can be drag-reordered in the
 * admin list (Font, Doodle, Filter). Smaller = earlier; the API returns items in this
 * order. New items default to 0 so they keep showing first until the list is arranged.
 */
return new class extends Migration
{
    private array $tables = ['fonts', 'doodles', 'filters'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'sort_order')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedInteger('sort_order')->default(0)->after('status');
                    $t->index('sort_order');
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'sort_order')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('sort_order'));
            }
        }
    }
};
