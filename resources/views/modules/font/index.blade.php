@extends('layouts.module-index', ['searchPlaceholder' => 'Search font name or #id…'])

@section('tbody-attrs') data-reorder="{{ route($module . '.items.reorder') }}" data-allow-drag @endsection

@section('thead')
    <th>#</th><th>Preview</th><th>Font name</th><th>Font file</th><th>Apps</th><th>Type</th><th>Status</th><th class="text-end">Actions</th>
@endsection

@section('tbody')
    @forelse ($items as $item)
        @php $family = 'ngd-font-' . $item->id; @endphp
        <tr draggable="true" data-row-id="{{ $item->id }}">
            <td class="id-badge">{{ $item->id }}<i class="bi bi-grip-vertical drag-grip ms-2" title="Drag to reorder"></i></td>
            <td>
                {{-- Declared inline so rows loaded by AJAX search/pagination get their font too. --}}
                <style>@font-face { font-family: '{{ $family }}'; src: url('{{ $item->fileUrl('file') }}'); font-display: swap; }</style>
                <div class="font-sample" style="font-family: '{{ $family }}', sans-serif;" title="{{ $item->name }}">Aa Bb</div>
            </td>
            <td class="fw-semibold">{{ $item->name }}</td>
            <td>
                <span class="mono small">{{ $item->file }}</span>
                @if ($item->preview)<div><small class="text-muted"><i class="bi bi-image me-1"></i>has preview</small></div>@endif
            </td>
            <td>@include('partials.apps-cell', ['apps' => $item->apps])</td>
            <td>@include('partials.switch', ['url' => route($module . '.items.toggle', $item->id), 'value' => $item->is_paid, 'field' => 'is_paid', 'on' => 'Paid', 'off' => 'Free'])</td>
            <td>@include('partials.switch', ['url' => route($module . '.items.toggle', $item->id), 'value' => $item->status])</td>
            <td>@include('partials.actions', ['edit' => route($module . '.items.edit', $item->id), 'delete' => route($module . '.items.destroy', $item->id)])</td>
        </tr>
    @empty
        <tr><td colspan="8"><div class="empty-state"><i class="bi {{ $cfg['icon'] }}"></i>No fonts found.</div></td></tr>
    @endforelse
@endsection

@include('partials.item-reorder')

@push('styles')
<style>
    .font-sample { font-size: 1.6rem; line-height: 1.1; min-width: 92px; padding: 6px 12px; border-radius: 10px;
                   background: #f1f5f9; color: var(--ink, #0f172a); display: inline-block; white-space: nowrap; }
</style>
@endpush
