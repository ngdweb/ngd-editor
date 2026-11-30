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

        <div class="col-lg-7">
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

        <div class="col-lg-5">
            <label class="form-label">Live preview</label>
            <div class="flt-compare">
                <figure>
                    @include('modules.filter._swatch', ['uid' => 'orig', 'matrix' => null, 'class' => 'flt-big', 'photo' => true])
                    <figcaption>Original</figcaption>
                </figure>
                <figure>
                    @include('modules.filter._swatch', ['uid' => 'live', 'matrix' => \App\Models\Filter::matrixFor((float) $val('saturation'), (float) $val('brightness'), (float) $val('contrast'), (float) $val('red'), (float) $val('green'), (float) $val('blue')), 'class' => 'flt-big', 'photo' => true])
                    <figcaption>With filter</figcaption>
                </figure>
            </div>
            <label class="btn btn-soft btn-sm mt-2">
                <i class="bi bi-image me-1"></i>Try on your own photo
                <input type="file" accept="image/*" id="flt-photo" hidden>
            </label>
            <div class="hint">Approximate preview — the photo stays in your browser and is not uploaded.</div>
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
    .adj-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 18px; }
    @media (max-width: 575.98px) { .adj-grid { grid-template-columns: 1fr; } }
    .adj { border: 1px solid var(--line, #e2e8f0); border-radius: 12px; padding: 10px 12px 6px; background: #fff; }
    .adj-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-width: 0; }
    .adj-head label { font-weight: 600; font-size: .84rem; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .adj-num { flex: 0 0 64px; width: 64px; text-align: right; padding-left: 4px; padding-right: 6px; }
    .adj-foot { display: flex; justify-content: space-between; align-items: center; font-size: .72rem; color: var(--muted, #64748b); }
    .flt-compare { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .flt-compare figure { margin: 0; }
    .flt-compare figcaption { font-size: .76rem; color: var(--muted, #64748b); text-align: center; margin-top: 4px; }
    .flt-big { width: 100%; height: auto; aspect-ratio: 3 / 2; border-radius: 12px; display: block; box-shadow: 0 0 0 1px rgba(15, 23, 42, .08); }
</style>
@endpush

@push('scripts')
<script>
(function () {
    // Same maths as App\Models\Filter::matrixFor (keep both in sync).
    function matrix(s, b, c, r, g, bl) {
        const lr = 0.2126, lg = 0.7152, lb = 0.0722;
        const sat = [
            [lr * (1 - s) + s, lg * (1 - s), lb * (1 - s)],
            [lr * (1 - s), lg * (1 - s) + s, lb * (1 - s)],
            [lr * (1 - s), lg * (1 - s), lb * (1 - s) + s],
        ];
        const off = (1 - c) / 2 + b / 255;
        const rows = [r, g, bl].map((k, i) => [k * c * sat[i][0], k * c * sat[i][1], k * c * sat[i][2], 0, k * off]);
        rows.push([0, 0, 0, 1, 0]);
        return rows.flat().map((v) => +v.toFixed(4)).join(' ');
    }

    const keys = ['saturation', 'brightness', 'contrast', 'red', 'green', 'blue'];
    const num = (k) => document.getElementById('num-' + k);
    const rng = (k) => document.getElementById('rng-' + k);
    const live = document.querySelector('#flt-live [data-matrix]');

    function update() {
        const v = keys.map((k) => parseFloat(num(k).value));
        if (live && v.every((x) => !Number.isNaN(x))) live.setAttribute('values', matrix(...v));
    }

    keys.forEach((k) => {
        rng(k).addEventListener('input', () => { num(k).value = rng(k).value; update(); });
        num(k).addEventListener('input', () => { if (num(k).value !== '') rng(k).value = num(k).value; update(); });
    });
    document.addEventListener('click', (e) => {
        const one = e.target.closest('[data-reset]');
        if (one) { const k = one.dataset.reset; num(k).value = rng(k).value = one.dataset.default; update(); }
        if (e.target.closest('[data-reset-all]')) {
            document.querySelectorAll('[data-reset]').forEach((b) => { num(b.dataset.reset).value = rng(b.dataset.reset).value = b.dataset.default; });
            update();
        }
    });

    // Optional: preview on the admin's own photo (client-side only, never uploaded).
    document.getElementById('flt-photo').addEventListener('change', (e) => {
        const f = e.target.files[0];
        if (!f) return;
        const url = URL.createObjectURL(f);
        document.querySelectorAll('image[data-photo]').forEach((img) => { img.setAttribute('href', url); img.setAttribute('visibility', 'visible'); });
    });

    update();
})();
</script>
@endpush
