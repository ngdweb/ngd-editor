{{--
    Two-step popup: (1) every module → (2) that module's categories, ticked for this app.
    @param array $pickerModules  @param array $pickerSelected   (from AppController::categoryPicker)
--}}
<script type="application/json" id="cat-picker-data">@json(['modules' => $pickerModules, 'selected' => $pickerSelected])</script>

<div class="modal fade" id="catModal" tabindex="-1" aria-hidden="true" aria-labelledby="cm-title">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 rounded-4 overflow-hidden">
            <div class="modal-header">
                <button type="button" class="btn btn-sm btn-light border me-2" id="cm-back" hidden title="All modules"><i class="bi bi-arrow-left"></i></button>
                <h5 class="modal-title fw-bold" id="cm-title">Select a module</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                {{-- Step 1: modules --}}
                <div id="cm-step-modules">
                    <p class="text-muted small mb-3">Pick a module to choose what this app gets from it — its categories, or (Font, Doodle) the items themselves.</p>
                    <div class="cm-modules" id="cm-modules"></div>
                </div>

                {{-- Step 2: categories of one module --}}
                <div id="cm-step-cats" hidden>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                        <div class="app-search flex-grow-1 m-0">
                            <i class="bi bi-search"></i>
                            <input type="text" id="cm-search" class="form-control" placeholder="Search categories…" autocomplete="off">
                        </div>
                        <button type="button" class="btn btn-sm btn-link p-0" id="cm-all">Select all</button>
                        <span class="text-muted">·</span>
                        <button type="button" class="btn btn-sm btn-link p-0" id="cm-none">Clear</button>
                    </div>
                    <div class="app-picker" id="cm-list"></div>
                    <div class="text-muted small mt-2" id="cm-noresult" hidden><i class="bi bi-search me-1"></i><span id="cm-noresult-text">No categories match your search.</span></div>
                    <div class="cm-empty" id="cm-empty" hidden>
                        <i class="bi bi-folder2-open"></i>
                        <div id="cm-empty-text">No categories in this module yet.</div>
                        <a href="#" class="btn btn-soft btn-sm mt-2" id="cm-create" target="_blank" rel="noopener"><i class="bi bi-plus-lg me-1"></i><span id="cm-create-text">Add a category</span></a>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="text-muted small me-auto" id="cm-foot">0 selected in total</span>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal"><i class="bi bi-check2 me-1"></i>Done</button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    .cat-field { border: 1px solid var(--line, #e2e8f0); border-radius: 14px; padding: 14px 16px; background: #fff; }
    .cat-field-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .cat-summary { margin-top: 12px; }
    .cat-summary:empty { display: none; }
    .cat-summary .acm-group { margin-bottom: 10px; }
    .cat-summary .acm-head .btn-link { font-weight: 600; font-size: .78rem; }
    .cat-none { margin-top: 12px; padding: 14px; border: 1.5px dashed var(--line, #e2e8f0); border-radius: 12px; color: var(--muted, #64748b); font-size: .88rem; text-align: center; }
    .cm-modules { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; }
    .cm-module { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 4px; padding: 14px; text-align: left;
                 border: 1.5px solid var(--line, #e2e8f0); border-radius: 14px; background: #fff; transition: .15s; }
    .cm-module:hover { border-color: #c7d2fe; background: #fbfbff; transform: translateY(-1px); }
    .cm-module.has-sel { border-color: var(--brand, #4f46e5); background: var(--brand-soft, #eef2ff); }
    .cm-module .cm-ic { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; background: var(--brand-soft, #eef2ff); color: var(--brand, #4f46e5); font-size: 1.15rem; margin-bottom: 4px; }
    .cm-module.has-sel .cm-ic { background: var(--brand, #4f46e5); color: #fff; }
    .cm-module .cm-mt { font-weight: 700; color: var(--ink, #0f172a); }
    .cm-module .cm-mc { font-size: .76rem; color: var(--muted, #64748b); }
    .cm-module .cm-badge { position: absolute; top: 10px; right: 10px; font-size: .7rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: var(--brand, #4f46e5); color: #fff; }
    #cm-list .app-option { padding: 10px 12px; }
    .cm-thumb { width: 42px; height: 42px; flex: 0 0 42px; border-radius: 9px; overflow: hidden; background: #f1f5f9; display: grid; place-items: center; color: #94a3b8; }
    .cm-thumb img, .cm-thumb canvas { width: 100%; height: 100%; object-fit: cover; display: block; }
    .cm-meta { font-size: .72rem; color: var(--muted, #64748b); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cm-meta .chip { font-size: .64rem; padding: 1px 7px; }
    .cm-empty { text-align: center; padding: 28px 10px; color: var(--muted, #64748b); }
    .cm-empty > .bi { font-size: 1.8rem; display: block; margin-bottom: 6px; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    const dataEl = document.getElementById('cat-picker-data');
    const modalEl = document.getElementById('catModal');
    if (!dataEl || !modalEl) return;

    const data = JSON.parse(dataEl.textContent);
    const modules = data.modules;
    const byKey = Object.fromEntries(modules.map((m) => [m.key, m]));
    const sel = {};
    modules.forEach((m) => { sel[m.key] = new Set((data.selected[m.key] || []).map(Number)); });

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = (id) => document.getElementById(id);
    const modal = new bootstrap.Modal(modalEl);
    const totalSelected = () => modules.reduce((n, m) => n + sel[m.key].size, 0);
    let current = null;

    // ── Form side: hidden inputs + summary ──────────────────────────────
    function renderInputs() {
        $('cat-inputs').innerHTML = modules.flatMap((m) =>
            [...sel[m.key]].map((id) => `<input type="hidden" name="categories[${esc(m.key)}][]" value="${Number(id)}">`)
        ).join('');
    }

    function renderSummary() {
        const total = totalSelected();
        $('cat-total').textContent = `${total} selected`;
        const groups = modules.filter((m) => sel[m.key].size > 0).map((m) => {
            const names = m.categories.filter((c) => sel[m.key].has(c.id));
            const shown = names.slice(0, 8).map((c) => `<span class="chip ${c.active ? 'chip-brand' : 'chip-warn'}" title="${c.active ? '' : 'Inactive'}">${esc(c.name)}</span>`).join('');
            const more = names.length > 8 ? `<span class="chip">+${names.length - 8} more</span>` : '';
            return `<div class="acm-group">
                <div class="acm-head"><i class="bi ${esc(m.icon)}"></i><span>${esc(m.title)}</span>
                    <span class="acm-count">${names.length}</span>
                    <button type="button" class="btn btn-link btn-sm p-0" data-cat-open="${esc(m.key)}">Edit</button></div>
                <div class="acm-chips">${shown}${more}</div></div>`;
        });
        $('cat-summary').innerHTML = groups.length ? groups.join('')
            : '<div class="cat-none"><i class="bi bi-info-circle me-1"></i>No categories selected yet — this app gets no content from the API until you select some.</div>';
    }

    function changed() {
        renderInputs();
        renderSummary();
        $('cm-foot').textContent = `${totalSelected()} selected in total`;
    }

    // ── Popup step 1: modules ────────────────────────────────────────────
    function showModules() {
        current = null;
        $('cm-title').textContent = 'Select a module';
        $('cm-back').hidden = true;
        $('cm-step-modules').hidden = false;
        $('cm-step-cats').hidden = true;
        $('cm-modules').innerHTML = modules.map((m) => {
            const n = sel[m.key].size, all = m.categories.length;
            return `<button type="button" class="cm-module ${n ? 'has-sel' : ''}" data-module="${esc(m.key)}">
                <span class="cm-ic"><i class="bi ${esc(m.icon)}"></i></span>
                <span class="cm-mt">${esc(m.title)}</span>
                <span class="cm-mc">${all ? `${all} ${esc(all === 1 ? m.noun : m.nouns)}` : `No ${esc(m.nouns)} yet`}</span>
                ${n ? `<span class="cm-badge">${n} selected</span>` : ''}</button>`;
        }).join('');
    }

    // ── Popup step 2: one module's categories ─────────────────────────────
    function showModule(key) {
        const m = byKey[key];
        if (!m) return showModules();
        current = key;
        $('cm-title').innerHTML = `<i class="bi ${esc(m.icon)} me-2"></i>${esc(m.heading)}`;
        $('cm-back').hidden = false;
        $('cm-step-modules').hidden = true;
        $('cm-step-cats').hidden = false;
        $('cm-search').value = '';
        $('cm-search').placeholder = `Search ${m.nouns}…`;
        $('cm-noresult-text').textContent = `No ${m.nouns} match your search.`;
        $('cm-empty-text').textContent = `No ${m.nouns} in this module yet.`;
        $('cm-create-text').textContent = `Add a ${m.noun}`;
        $('cm-create').href = m.create_url;
        renderList();
    }

    function renderList() {
        const m = byKey[current];
        const q = $('cm-search').value.trim().toLowerCase();
        const rows = m.categories.filter((c) => !q || c.name.toLowerCase().includes(q));
        $('cm-empty').hidden = m.categories.length > 0;
        $('cm-noresult').hidden = !(m.categories.length && !rows.length);
        $('cm-all').parentElement.hidden = m.categories.length === 0; // no search bar for an empty module
        $('cm-list').innerHTML = rows.map((c) => {
            const meta = [
                c.active ? '' : '<span class="chip chip-warn">Inactive</span>',
                c.others.length ? `Also in: ${esc(c.others.join(', '))}` : '',
            ].filter(Boolean).join(' ');
            return `<label class="app-option" title="${esc(c.name)}">
                <input type="checkbox" value="${Number(c.id)}" ${sel[current].has(c.id) ? 'checked' : ''}>
                <span class="cm-thumb">${c.image ? `<img src="${esc(c.image)}" alt="" loading="lazy">` : '<i class="bi bi-image"></i>'}</span>
                <span class="app-option-body"><span class="app-option-name">${esc(c.name)}</span>
                    ${meta ? `<span class="cm-meta">${meta}</span>` : ''}</span>
                <i class="bi bi-check-circle-fill app-option-check"></i></label>`;
        }).join('');
    }

    // ── Events ────────────────────────────────────────────────────────────
    document.addEventListener('click', (e) => {
        const open = e.target.closest('[data-cat-open]');
        if (open) {
            e.preventDefault();
            open.dataset.catOpen ? showModule(open.dataset.catOpen) : showModules();
            modal.show();
        }
        const mod = e.target.closest('#cm-modules [data-module]');
        if (mod) showModule(mod.dataset.module);
    });
    $('cm-back').addEventListener('click', showModules);
    $('cm-list').addEventListener('change', (e) => {
        if (!current || !e.target.matches('input[type=checkbox]')) return;
        const id = Number(e.target.value);
        e.target.checked ? sel[current].add(id) : sel[current].delete(id);
        changed();
    });
    $('cm-search').addEventListener('input', renderList);
    $('cm-all').addEventListener('click', () => {   // ticks only what the search shows
        $('cm-list').querySelectorAll('input[type=checkbox]').forEach((b) => { b.checked = true; sel[current].add(Number(b.value)); });
        changed();
    });
    $('cm-none').addEventListener('click', () => {
        $('cm-list').querySelectorAll('input[type=checkbox]').forEach((b) => { b.checked = false; sel[current].delete(Number(b.value)); });
        changed();
    });

    changed();
})();
</script>
@endpush
