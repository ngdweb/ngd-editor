@extends('layouts.module-form')
@section('form-sub', 'A colour filter: its name and the six values the app applies to a photo.')

@php
    $adjust = \App\Models\Filter::ADJUSTMENTS;
    $val    = fn ($k) => old($k, $item->exists ? $item->{$k} : $adjust[$k]['default']);
@endphp

@section('fields')
    <div class="row g-3">
        <div class="col-md-6">@include('partials.category-select', ['selected' => $item->category_id])</div>
        <div class="col-md-6">
            <label class="form-label" for="name">Filter name <span class="req">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $item->name) }}" required maxlength="150" placeholder="e.g. Warm Glow">
        </div>

        <div class="col-12">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <label class="form-label m-0">Adjustments <span class="req">*</span></label>
                <button type="button" class="btn btn-sm btn-link p-0" data-reset-all><i class="bi bi-arrow-counterclockwise me-1"></i>Reset all</button>
            </div>
            <div class="adj-grid">
                @foreach ($adjust as $key => $a)
                    <div class="adj">
                        <div class="adj-head">
                            <label for="num-{{ $key }}">{{ $a['label'] }}</label>
                            <input type="number" class="form-control form-control-sm adj-num @error($key) is-invalid @enderror" id="num-{{ $key }}" name="{{ $key }}"
                                   value="{{ $val($key) }}" min="{{ $a['min'] }}" max="{{ $a['max'] }}" step="{{ $a['step'] }}" required data-key="{{ $key }}">
                        </div>
                        <input type="range" class="form-range" id="rng-{{ $key }}" value="{{ $val($key) }}" min="{{ $a['min'] }}" max="{{ $a['max'] }}" step="{{ $a['step'] }}" data-key="{{ $key }}" aria-label="{{ $a['label'] }}">
                        <div class="adj-foot">
                            <span>{{ $a['min'] }}</span>
                            <button type="button" class="btn btn-link btn-sm p-0" data-reset="{{ $key }}" data-default="{{ $a['default'] }}">Reset to {{ $a['default'] }}</button>
                            <span>{{ $a['max'] }}</span>
                        </div>
                        @error($key)<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
            <div class="hint">Saturation, contrast and red/green/blue: <b>1</b> = unchanged. Brightness: <b>0</b> = unchanged (added on a 0–255 scale).</div>
        </div>

        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'is_paid', 'title' => 'Paid content', 'desc' => 'Returned as is_paid: true in the API.', 'checked' => old('is_paid', $item->is_paid)])
        </div>
        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'status', 'title' => 'Active', 'desc' => 'Only active filters are returned by the API.', 'checked' => old('status', $item->status)])
        </div>
    </div>
@endsection

@push('styles')
<style>
    .adj-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px 18px; }
    @media (max-width: 991.98px) { .adj-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575.98px) { .adj-grid { grid-template-columns: 1fr; } }
    .adj { border: 1px solid var(--line, #e2e8f0); border-radius: 12px; padding: 10px 12px 6px; background: #fff; }
    .adj-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-width: 0; }
    .adj-head label { font-weight: 600; font-size: .84rem; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .adj-num { flex: 0 0 64px; width: 64px; text-align: right; padding-left: 4px; padding-right: 6px; }
    .adj-foot { display: flex; justify-content: space-between; align-items: center; font-size: .72rem; color: var(--muted, #64748b); }
</style>
@endpush

@push('scripts')
<script>
(function () {
    // Keep each slider and its number box in sync.
    const keys = ['saturation', 'brightness', 'contrast', 'red', 'green', 'blue'];
    const num = (k) => document.getElementById('num-' + k);
    const rng = (k) => document.getElementById('rng-' + k);

    keys.forEach((k) => {
        rng(k).addEventListener('input', () => { num(k).value = rng(k).value; });
        num(k).addEventListener('input', () => { if (num(k).value !== '') rng(k).value = num(k).value; });
    });
    document.addEventListener('click', (e) => {
        const one = e.target.closest('[data-reset]');
        if (one) { const k = one.dataset.reset; num(k).value = rng(k).value = one.dataset.default; }
        if (e.target.closest('[data-reset-all]')) {
            document.querySelectorAll('[data-reset]').forEach((b) => { num(b.dataset.reset).value = rng(b.dataset.reset).value = b.dataset.default; });
        }
    });
})();
</script>
@endpush
