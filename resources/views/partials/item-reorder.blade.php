{{-- Drag-to-reorder for a sortable module's list rows (Font, Doodle, Filter).
     The <tbody> carries data-reorder="{save url}". Each <tr> has data-row-id and a
     grip handle (data-drag). Uses the shared pointer-based ngdSortable so it works on
     mouse and touch, and re-binds after the toolbar reloads the list over AJAX. --}}
@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    async function save(tb) {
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
    }

    function bind(root) {
        (root || document).querySelectorAll('tbody[data-reorder]').forEach((tb) => {
            if (!window.ngdSortable) return;
            ngdSortable(tb, {
                item: 'tr[data-row-id]',
                cancel: 'a, button, input, label, select, .form-check',
                axis: 'y',
                onReorder: () => save(tb),
            });
        });
    }

    bind(document);
    // The list area reloads its rows over AJAX (search, filters, pagination); re-bind the new tbody.
    document.addEventListener('list:updated', (e) => bind(e.target));
})();
</script>
<style>
    tbody[data-reorder] tr[data-row-id] { cursor: grab; }
    tbody[data-reorder] tr[data-row-id]:active { cursor: grabbing; }
    tbody[data-reorder] tr.ngd-dragging { opacity: .45; }
</style>
@endpush
