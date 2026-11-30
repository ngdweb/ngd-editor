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

        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'is_paid', 'title' => 'Paid content', 'desc' => 'Returned as is_paid: true in the API.', 'checked' => old('is_paid', $item->is_paid)])
        </div>
        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'status', 'title' => 'Active', 'desc' => 'Only active fonts are returned by the API.', 'checked' => old('status', $item->status)])
        </div>
    </div>
@endsection
