@extends('layouts.module-form')
@section('form-sub', 'A doodle brush: its name, whether it draws a line or stamps an image, and its image.')

@section('fields')
    <div class="row g-3">
        <div class="col-12">@include('partials.served-to', ['noun' => 'doodle'])</div>
        <div class="col-md-6">
            <label class="form-label" for="name">Doodle name <span class="req">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $item->name) }}" required maxlength="150" placeholder="e.g. Heart">
        </div>
        <div class="col-md-6">
            <label class="form-label">Doodle type <span class="req">*</span></label>
            <div class="d-flex gap-2">
                @foreach (\App\Models\Doodle::TYPES as $value => $label)
                    <input type="radio" class="btn-check" name="doodle_type" id="dt_{{ $value }}" value="{{ $value }}" @checked(old('doodle_type', $item->doodle_type ?: 'image') === $value)>
                    <label class="btn btn-outline-secondary flex-fill" for="dt_{{ $value }}"><i class="bi bi-{{ $value === 'line' ? 'pencil' : 'image' }} me-1"></i>{{ $label }}</label>
                @endforeach
            </div>
            <div class="hint">Line = draws a stroke · Image = stamps this image</div>
            @error('doodle_type')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            @include('partials.file-input', ['name' => 'image', 'label' => 'Image', 'accept' => 'image/webp', 'required' => !$item->exists, 'hint' => 'WebP only · max 10 MB', 'current' => $item->image, 'current_url' => $item->fileUrl('image')])
        </div>
        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'is_paid', 'title' => 'Paid content', 'desc' => 'Returned as is_paid: true in the API.', 'checked' => old('is_paid', $item->is_paid)])
        </div>
        <div class="col-md-6">
            @include('partials.switch-row', ['name' => 'status', 'title' => 'Active', 'desc' => 'Only active doodles are returned by the API.', 'checked' => old('status', $item->status)])
        </div>
    </div>
@endsection
