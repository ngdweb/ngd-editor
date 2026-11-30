@extends('layouts.app')
@section('title', ($category->exists ? 'Edit ' : 'Add ') . $cfg['title'] . ' Category')
@section('crumbs')<a href="{{ route('dashboard') }}">Overview</a> / {{ $cfg['title'] }} / <a href="{{ route('categories.index', $module) }}">Categories</a> / {{ $category->exists ? 'Edit' : 'Add' }} @endsection

@section('content')
    <div class="panel form-panel">
        <div class="panel-head">
            <div>
                <h2>{{ $category->exists ? $category->name : 'New ' . strtolower($cfg['title']) . ' category' }}</h2>
                <div class="sub">Category name and image. Which apps get it is chosen from the App screen.</div>
            </div>
            <a href="{{ route('categories.index', $module) }}" class="btn btn-light border ms-auto"><i class="bi bi-arrow-left me-1"></i>Back</a>
        </div>
        <form method="POST" enctype="multipart/form-data"
              action="{{ $category->exists ? route('categories.update', [$module, $category->id]) : route('categories.store', $module) }}">
            @csrf
            @if ($category->exists) @method('PUT') @endif
            <div class="panel-body">
                @include('partials.errors')
                <div class="row g-3">
                    <div class="col-12">
                        {{-- Apps are assigned from the App form (Apps → Add/Edit → Categories), not here. --}}
                        <div class="cat-apps-info">
                            <i class="bi bi-phone"></i>
                            <div>
                                @if ($category->exists && $category->apps->isNotEmpty())
                                    <div class="fw-semibold mb-1">Served to {{ $category->apps->count() }} {{ \Illuminate\Support\Str::plural('app', $category->apps->count()) }}</div>
                                    <div class="app-chips">
                                        @foreach ($category->apps as $a)
                                            <span class="chip chip-brand" title="{{ $a->package_name }}">{{ $a->app_name }}</span>
                                        @endforeach
                                    </div>
                                @elseif ($category->exists)
                                    <div class="fw-semibold">Not assigned to any app yet</div>
                                    <div class="text-muted small">It is hidden from every API until an app selects it.</div>
                                @else
                                    <div class="fw-semibold">Apps are chosen from the App screen</div>
                                    <div class="text-muted small">Save this category, then open <b>Apps → Add / Edit app → Categories</b> and select it for each app.</div>
                                @endif
                                @if ($category->exists)
                                    <div class="text-muted small mt-1">To change which apps get it, use <a href="{{ route('apps.index') }}">Apps → Edit app → Categories</a>.</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name">Category name <span class="req">*</span></label>
                        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $category->name) }}" required maxlength="150" placeholder="e.g. Birthday">
                    </div>

                    @if (!empty($cfg['category_orientation']))
                        <div class="col-md-6">
                            <label class="form-label">Orientation <span class="req">*</span></label>
                            <div class="d-flex gap-2">
                                @foreach (['portrait' => 'phone', 'landscape' => 'aspect-ratio'] as $o => $icon)
                                    <input type="radio" class="btn-check" name="orientation" id="o_{{ $o }}" value="{{ $o }}" @checked(old('orientation', $category->orientation ?: 'portrait') === $o)>
                                    <label class="btn btn-outline-secondary flex-fill" for="o_{{ $o }}"><i class="bi bi-{{ $icon }} me-1"></i>{{ ucfirst($o) }}</label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if (!empty($cfg['category_paid']))
                        <div class="col-md-6">
                            <label class="form-label">Type</label>
                            @include('partials.switch-row', ['name' => 'is_paid', 'title' => 'Paid ' . strtolower($cfg['item_title']), 'desc' => 'The whole category is paid · returned as is_paid: true in the API.', 'checked' => old('is_paid', $category->is_paid)])
                        </div>
                    @endif

                    <div class="col-md-6">
                        @include('partials.file-input', [
                            'name' => 'image', 'label' => 'Category image', 'accept' => 'image/webp',
                            'required' => !$category->exists, 'hint' => 'WebP only · max 5 MB', 'current' => $category->image, 'current_url' => $category->imageUrl(),
                        ])
                    </div>
                    <div class="col-md-6">
                        @include('partials.switch-row', ['name' => 'status', 'title' => 'Active', 'desc' => 'Inactive categories are hidden from the API.', 'checked' => old('status', $category->status)])
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ $category->exists ? 'Update category' : 'Save category' }}</button>
                <a href="{{ route('categories.index', $module) }}" class="btn btn-light border">Cancel</a>
            </div>
        </form>
    </div>
@endsection


@push('styles')
<style>
    .cat-apps-info { display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px; border-radius: 12px;
                     background: var(--brand-soft, #eef2ff); border: 1px solid rgba(79, 70, 229, .15); }
    .cat-apps-info > .bi { font-size: 1.2rem; color: var(--brand, #4f46e5); margin-top: 2px; }
</style>
@endpush
