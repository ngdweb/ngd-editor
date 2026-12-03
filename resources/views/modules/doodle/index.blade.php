@extends('layouts.module-index', ['searchPlaceholder' => 'Search doodle name, type or #id…'])

@section('tbody-attrs') data-reorder="{{ route($module . '.items.reorder') }}" data-allow-drag @endsection

@section('thead')
    <th>#</th><th>Image</th><th>Name</th><th>Doodle type</th><th>Apps</th><th>Type</th><th>Status</th><th class="text-end">Actions</th>
@endsection

@section('tbody')
    @forelse ($items as $item)
        <tr draggable="true" data-row-id="{{ $item->id }}">
            <td class="id-badge">{{ $item->id }}<i class="bi bi-grip-vertical drag-grip ms-2" title="Drag to reorder"></i></td>
            <td>@include('partials.thumb', ['url' => $item->fileUrl('image'), 'class' => 'thumb-lg'])</td>
            <td class="fw-semibold">{{ $item->name }}</td>
            <td>
                <span class="chip"><i class="bi bi-{{ $item->doodle_type === 'line' ? 'pencil' : 'image' }}"></i>{{ \App\Models\Doodle::TYPES[$item->doodle_type] ?? ucfirst($item->doodle_type) }}</span>
            </td>
            <td>@include('partials.apps-cell', ['apps' => $item->apps])</td>
            <td>@include('partials.switch', ['url' => route($module . '.items.toggle', $item->id), 'value' => $item->is_paid, 'field' => 'is_paid', 'on' => 'Paid', 'off' => 'Free'])</td>
            <td>@include('partials.switch', ['url' => route($module . '.items.toggle', $item->id), 'value' => $item->status])</td>
            <td>@include('partials.actions', ['edit' => route($module . '.items.edit', $item->id), 'delete' => route($module . '.items.destroy', $item->id)])</td>
        </tr>
    @empty
        <tr><td colspan="8"><div class="empty-state"><i class="bi {{ $cfg['icon'] }}"></i>No doodles found.</div></td></tr>
    @endforelse
@endsection

@include('partials.item-reorder')
