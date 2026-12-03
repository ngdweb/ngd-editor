{{-- Drag-to-reorder for a sortable module's list rows (Font, Doodle, Filter).
     The <tbody> carries data-reorder="{save url}" (and data-allow-drag so protected
     images don't block the drag). Each <tr> has draggable + data-row-id. Delegated on
     document so it keeps working after the toolbar reloads the list over AJAX. --}}
@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let dragged = null, body = null;

    // Don't start a row drag from a control inside the row.
    const fromControl = (t) => t.closest('a, button, input, label, select, .form-check, [data-remove]');

    document.addEventListener('dragstart', (e) => {
        const row = e.target.closest('tr[data-row-id]');
        const tb  = row && row.closest('tbody[data-reorder]');
        if (!row || !tb || fromControl(e.target)) return;
        dragged = row; body = tb;
        row.classList.add('row-dragging');
        if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
    });

    document.addEventListener('dragover', (e) => {
        if (!dragged || !body) return;
        const over = e.target.closest('tr[data-row-id]');
        if (!over || over === dragged || over.closest('tbody') !== body) return;
        e.preventDefault();
        const r = over.getBoundingClientRect();
        body.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
    });

    document.addEventListener('dragend', async () => {
        if (!dragged || !body) return;
        const tb = body, row = dragged;
        dragged = null; body = null;
        row.classList.remove('row-dragging');

        const url   = tb.getAttribute('data-reorder');
        const order = [...tb.querySelectorAll('tr[data-row-id]')].map((tr) => tr.dataset.rowId);
        if (!url || !order.length) return;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ order }),
            });
            if (!res.ok) throw new Error();
            if (window.notify) notify('success', 'Order saved');
        } catch {
            if (window.notify) notify('error', 'Could not save the order — reloading');
            setTimeout(() => location.reload(), 600);
        }
    });
})();
</script>
<style>
    tbody[data-reorder] tr[data-row-id] { cursor: grab; }
    tbody[data-reorder] tr[data-row-id]:active { cursor: grabbing; }
    tbody[data-reorder] tr.row-dragging { opacity: .45; }
    .drag-grip { cursor: grab; color: var(--muted, #94a3b8); }
</style>
@endpush
