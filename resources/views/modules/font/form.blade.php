@extends('layouts.module-form')
@section('form-sub', 'A font file (.ttf or .otf), an optional preview image and whether it is free or paid.')

@section('fields')
    <div class="row g-3">
        <div class="col-12">@include('partials.served-to', ['noun' => 'font'])</div>
        <div class="col-12">
            <label class="form-label" for="name">Font name <span class="req">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $item->name) }}" required maxlength="150" placeholder="e.g. Pacifico">
        </div>
        <div class="col-md-6">
            @include('partials.file-input', ['name' => 'file', 'label' => 'Font file', 'accept' => '.ttf,.otf', 'required' => !$item->exists, 'hint' => '.ttf or .otf · max 20 MB', 'current' => $item->file, 'image' => false])
        </div>
        <div class="col-md-6">
            @include('partials.file-input', ['name' => 'preview', 'label' => 'Preview image (optional)', 'accept' => 'image/webp', 'required' => false, 'hint' => 'WebP only · max 5 MB · shown in the app font list', 'current' => $item->preview, 'current_url' => $item->fileUrl('preview')])
        </div>

        <div class="col-12">
            <label class="form-label" for="font-sample-text">Live preview</label>
            <div class="font-preview">
                <input type="text" id="font-sample-text" class="form-control form-control-sm mb-2" value="The quick brown fox jumps over the lazy dog" maxlength="80" aria-label="Preview text">
                <div id="font-preview-out" class="font-preview-out">The quick brown fox jumps over the lazy dog</div>
                <div class="hint mb-0" id="font-preview-note">{{ $item->exists ? 'Showing the saved font. Choose a new file to preview it before saving.' : 'Choose a font file to preview it here.' }}</div>
            </div>
        </div>

        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'is_paid', 'title' => 'Paid content', 'desc' => 'Returned as is_paid: true in the API.', 'checked' => old('is_paid', $item->is_paid)])
        </div>
        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'status', 'title' => 'Active', 'desc' => 'Only active fonts are returned by the API.', 'checked' => old('status', $item->status)])
        </div>
    </div>
@endsection

@push('styles')
<style>
    .font-preview { border: 1px solid var(--line, #e2e8f0); border-radius: 14px; padding: 14px 16px; background: #fff; }
    .font-preview-out { font-size: 2rem; line-height: 1.25; padding: 14px 4px 10px; word-break: break-word; min-height: 3.5rem; }
    @if ($item->exists && $item->file)
        @font-face { font-family: 'ngd-font-saved'; src: url('{{ $item->fileUrl('file') }}'); font-display: swap; }
    @endif
</style>
@endpush

@push('scripts')
<script>
(function () {
    const out = document.getElementById('font-preview-out');
    const text = document.getElementById('font-sample-text');
    const note = document.getElementById('font-preview-note');
    const file = document.getElementById('f_file');
    text.addEventListener('input', () => { out.textContent = text.value || ' '; });
    @if ($item->exists && $item->file)
        out.style.fontFamily = "'ngd-font-saved', sans-serif";
    @endif

    // Preview a newly chosen file before it is uploaded.
    let n = 0;
    file?.addEventListener('change', async () => {
        const f = file.files[0];
        if (!f) return;
        if (!/\.(ttf|otf)$/i.test(f.name)) {
            note.textContent = 'Only .ttf or .otf font files are allowed.';
            return;
        }
        try {
            const face = new FontFace('ngd-font-new-' + (++n), await f.arrayBuffer());
            await face.load();
            document.fonts.add(face);
            out.style.fontFamily = `'${face.family}', sans-serif`;
            note.textContent = `Previewing “${f.name}” (not saved yet).`;
        } catch (e) {
            note.textContent = 'This file could not be read as a font.';
        }
    });
})();
</script>
@endpush
