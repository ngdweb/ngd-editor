{{--
    "Categories" section of the App form. The admin picks categories in a popup
    (module → its categories); the choices are posted as categories[module][] = id.
    categories_submitted tells the server this form manages the links.
--}}
<div class="col-12">
    <input type="hidden" name="categories_submitted" value="1">
    <div id="cat-inputs" hidden></div>

    <div class="cat-field">
        <div class="cat-field-head">
            <div>
                <label class="form-label m-0">Categories</label>
                <div class="hint m-0">Choose what this app gets from each module — categories, or fonts and doodles directly. Only these are returned by its API.</div>
            </div>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <span class="chip chip-brand" id="cat-total">0 selected</span>
                <button type="button" class="btn btn-primary btn-sm" data-cat-open><i class="bi bi-ui-checks-grid me-1"></i>Select categories</button>
            </div>
        </div>
        @error('categories.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
        <div id="cat-summary" class="cat-summary"></div>
    </div>
</div>
