@extends('layouts.module-index', ['searchPlaceholder' => 'Search filter name, category or #id…'])

@section('head-actions')
    <a href="{{ route('filter.items.import') }}" class="btn btn-soft"><i class="bi bi-filetype-csv me-1"></i>Import CSV</a>
@endsection

@section('tbody-attrs') data-reorder="{{ route($module . '.items.reorder') }}" data-allow-drag @endsection

@section('thead')
    <th>#</th><th>Preview</th><th>Name</th><th>Values</th><th>Category</th><th>Type</th><th>Status</th><th class="text-end">Actions</th>
@endsection

@section('tbody')
    @forelse ($items as $item)
        <tr draggable="true" data-row-id="{{ $item->id }}">
            <td class="id-badge">{{ $item->id }}<i class="bi bi-grip-vertical drag-grip ms-2" title="Drag to reorder"></i></td>
            <td>@include('modules.filter._swatch', ['uid' => 'row' . $item->id, 'matrix' => $item->colorMatrix()])</td>
            <td class="fw-semibold">{{ $item->name }}</td>
            <td>
                @php $fmt = fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'); @endphp
                <div class="flt-values mono">
                    <span title="Saturation">S {{ $fmt($item->saturation) }}</span>
                    <span title="Brightness">B {{ $fmt($item->brightness) }}</span>
                    <span title="Contrast">C {{ $fmt($item->contrast) }}</span>
                    <span title="Red / Green / Blue">RGB {{ $fmt($item->red) }} · {{ $fmt($item->green) }} · {{ $fmt($item->blue) }}</span>
                </div>
            </td>
            <td>@include('partials.category-cell')</td>
            <td>@include('partials.switch', ['url' => route($module . '.items.toggle', $item->id), 'value' => $item->is_paid, 'field' => 'is_paid', 'on' => 'Paid', 'off' => 'Free'])</td>
            <td>@include('partials.switch', ['url' => route($module . '.items.toggle', $item->id), 'value' => $item->status])</td>
            <td>@include('partials.actions', ['edit' => route($module . '.items.edit', $item->id), 'delete' => route($module . '.items.destroy', $item->id)])</td>
        </tr>
    @empty
        <tr><td colspan="8"><div class="empty-state"><i class="bi {{ $cfg['icon'] }}"></i>No filters found. Add one, or import your CSV.</div></td></tr>
    @endforelse
@endsection

@include('partials.item-reorder')

@push('styles')
<style>
    .flt-swatch { width: 84px; height: 56px; border-radius: 10px; display: block; box-shadow: 0 0 0 1px rgba(15, 23, 42, .08); }
    .flt-values { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: .76rem; color: var(--ink-2, #475569); max-width: 260px; }
</style>
@endpush
