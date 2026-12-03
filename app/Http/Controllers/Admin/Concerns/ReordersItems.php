<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Save the drag order of a sortable module's items (Font, Doodle, Filter).
 * The list sends the ids of the rows it shows, in their new order. Those ids keep the
 * slots they already occupy in the full list and are rewritten in the given order, so
 * dragging on one page (or within a filtered view) never disturbs items not shown.
 * sort_order is then 1..N over the whole module; the API returns items in this order.
 *
 * The host controller must expose cfg() returning the module config (with 'item_model'
 * and 'sortable').
 */
trait ReordersItems
{
    public function reorder(Request $request): JsonResponse
    {
        $cfg = $this->cfg();
        abort_unless(!empty($cfg['sortable']), 404);

        /** @var class-string<\Illuminate\Database\Eloquent\Model> $model */
        $model = $cfg['item_model'];

        $ids = collect($request->input('order', []))
            ->map(fn ($x) => (int) $x)->filter()->values();
        abort_if($ids->isEmpty(), 422);

        $all = $model::ordered()->pluck('id')->map(fn ($x) => (int) $x)->all();

        // Slots currently held by the submitted ids, filled with the new order.
        $slots = [];
        foreach ($all as $i => $id) {
            if ($ids->contains($id)) {
                $slots[] = $i;
            }
        }
        foreach ($slots as $k => $pos) {
            if (isset($ids[$k])) {
                $all[$pos] = $ids[$k];
            }
        }

        DB::transaction(function () use ($all, $model) {
            $position = 1;
            foreach ($all as $id) {
                $model::whereKey($id)->update(['sort_order' => $position++]);
            }
        });

        return response()->json(['success' => true]);
    }
}
