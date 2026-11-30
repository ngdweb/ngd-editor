@extends('layouts.app')
@section('title', 'Import Filters')
@section('crumbs')<a href="{{ route('dashboard') }}">Overview</a> / {{ $cfg['title'] }} / <a href="{{ route($module . '.items.index') }}">{{ $cfg['item_title'] }}</a> / Import CSV @endsection

@section('content')
    <div class="panel form-panel">
        <div class="panel-head">
            <div>
                <h2>Import filters from CSV</h2>
                <div class="sub">Load many filters at once — the same CSV format the old collage-maker app used.</div>
            </div>
            <a href="{{ route($module . '.items.index') }}" class="btn btn-light border ms-auto"><i class="bi bi-arrow-left me-1"></i>Back</a>
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route('filter.items.import.store') }}" id="import-form">
            @csrf
            <div class="panel-body">
                @include('partials.errors')
                <div class="row g-3">
                    <div class="col-12">
                        @php $selectedApps = old('app_ids', []); @endphp
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <label class="form-label mb-1">Apps <span class="req">*</span> <span class="text-muted fw-normal">— imported categories are served to every app you tick</span></label>
                            <div class="d-flex align-items-center gap-2">
                                <span class="chip chip-brand" id="app-count">0 selected</span>
                                @if ($apps->count() > 1)
                                    <button type="button" class="btn btn-sm btn-link p-0" data-apps-all>Select all</button>
                                    <span class="text-muted">·</span>
                                    <button type="button" class="btn btn-sm btn-link p-0" data-apps-none>Clear</button>
                                @endif
                            </div>
                        </div>
                        @error('app_ids')<div class="text-danger small mb-1">{{ $message }}</div>@enderror
                        @if ($apps->isEmpty())
                            <div class="hint text-warning"><i class="bi bi-exclamation-triangle"></i> No apps yet — <a href="{{ route('apps.create') }}">add an app</a> first.</div>
                        @else
                            <div class="app-picker {{ $apps->count() > 6 ? 'app-picker-scroll' : '' }}" id="app-picker">
                                @foreach ($apps as $a)
                                    <label class="app-option">
                                        <input type="checkbox" name="app_ids[]" value="{{ $a->id }}" @checked(in_array($a->id, $selectedApps))>
                                        <span class="app-option-body">
                                            <span class="app-option-name">{{ $a->app_name }}</span>
                                            <span class="app-option-pkg mono">{{ $a->package_name }}</span>
                                        </span>
                                        <i class="bi bi-check-circle-fill app-option-check"></i>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="col-md-6">
                        @include('partials.file-input', ['name' => 'csv', 'label' => 'CSV file', 'accept' => '.csv,text/csv', 'required' => true, 'hint' => '.csv · max 5 MB', 'image' => false])
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Expected format</label>
                        <div class="code-wrap">
                            <pre class="json mb-2">Category,Filter Name,Saturation,Brightness,Contrast,Red,Green,Blue,Type
Artistic,Oil Canvas,1.27,-15,1.53,1.29,1.1,1.3,Free
Vintage,Old Film,0.85,8,1.2,1.1,1,0.9,Pro</pre>
                        </div>
                        <ul class="hint ps-3 mb-0">
                            <li>Columns are matched by name, so their order doesn't matter. <b>Type</b> is optional (Free when missing).</li>
                            <li>Categories are found by name (or created, without an image — add images later from Categories).</li>
                            <li>Re-importing the same file <b>updates</b> existing filters instead of duplicating them.</li>
                            <li>Rows with an empty name or an out-of-range value are skipped and counted.</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" id="import-btn"><i class="bi bi-upload me-1"></i>Import filters</button>
                <a href="{{ route($module . '.items.index') }}" class="btn btn-light border">Cancel</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const picker = document.getElementById('app-picker');
    const count = document.getElementById('app-count');
    if (picker) {
        const boxes = () => [...picker.querySelectorAll('input[type=checkbox]')];
        const sync = () => { count.textContent = boxes().filter((b) => b.checked).length + ' selected'; };
        picker.addEventListener('change', sync);
        document.querySelector('[data-apps-all]')?.addEventListener('click', () => { boxes().forEach((b) => (b.checked = true)); sync(); });
        document.querySelector('[data-apps-none]')?.addEventListener('click', () => { boxes().forEach((b) => (b.checked = false)); sync(); });
        sync();
    }
    // A large CSV takes a few seconds — show progress and prevent double submits.
    document.getElementById('import-form').addEventListener('submit', () => {
        const btn = document.getElementById('import-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Importing…';
    });
})();
</script>
@endpush
