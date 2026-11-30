{{--
    Read-only "which apps get this" box for a flat-module form (Font, Doodle).
    Apps are chosen from Apps → Add/Edit app → Categories, not here.
    @param \App\Models\FlatItem $item  @param string $noun ("font", "doodle")
--}}
<div class="served-to">
    <i class="bi bi-phone"></i>
    <div>
        @if ($item->exists && $item->apps->isNotEmpty())
            <div class="fw-semibold mb-1">Served to {{ $item->apps->count() }} {{ \Illuminate\Support\Str::plural('app', $item->apps->count()) }}</div>
            <div class="app-chips">
                @foreach ($item->apps as $a)
                    <span class="chip chip-brand" title="{{ $a->package_name }}">{{ $a->app_name }}</span>
                @endforeach
            </div>
            <div class="text-muted small mt-1">To change which apps get it, use <a href="{{ route('apps.index') }}">Apps → Edit app → Categories</a>.</div>
        @elseif ($item->exists)
            <div class="fw-semibold">Not assigned to any app yet</div>
            <div class="text-muted small">Hidden from every API until an app selects it in <a href="{{ route('apps.index') }}">Apps → Edit app → Categories</a>.</div>
        @else
            <div class="fw-semibold">Apps are chosen from the App screen</div>
            <div class="text-muted small">Save this {{ $noun }}, then open <b>Apps → Add / Edit app → Categories</b> and select it for each app.</div>
        @endif
    </div>
</div>

@push('styles')
<style>
    .served-to { display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px; border-radius: 12px;
                 background: var(--brand-soft, #eef2ff); border: 1px solid rgba(79, 70, 229, .15); }
    .served-to > .bi { font-size: 1.2rem; color: var(--brand, #4f46e5); margin-top: 2px; }
</style>
@endpush
