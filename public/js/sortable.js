/*
 * ngdSortable — tiny pointer-based reordering (mouse, touch and pen).
 *
 * Native HTML5 drag-and-drop does not fire on touch screens, and in the item
 * forms it fights the click-to-replace image labels. This replaces it with
 * pointer events, dragged from a visible grip handle, so reordering works the
 * same way everywhere: Frame/Template rows, Baby Backdrop/Sticker tiles, the
 * category order popup and the Font/Doodle/Filter lists.
 *
 *   ngdSortable(container, {
 *       item:   '.pe-row',          // what gets reordered
 *       handle: '[data-drag]',      // grab area (defaults to the whole item)
 *       cancel: 'button, input',    // never start a drag from these (clicks still work)
 *       axis:   'y' | 'x',          // list (default) or horizontal/grid
 *       onReorder(itemsInOrder, movedEl)   // after a move settles
 *   })
 *
 * Grab the whole item by default; pass `cancel` to keep its real controls
 * (upload boxes, delete buttons, switches) clickable while everything else drags.
 *
 * Safe to call again on the same container (re-init replaces the old binding),
 * so it works after the list is reloaded over AJAX.
 */
(function () {
    'use strict';

    function ngdSortable(container, opts) {
        if (!container) return;
        opts = opts || {};
        const itemSel   = opts.item || '[data-sortable-item]';
        const handleSel = opts.handle || null;
        const cancelSel = opts.cancel || null;
        const axis      = opts.axis === 'x' ? 'x' : 'y';
        const onReorder = typeof opts.onReorder === 'function' ? opts.onReorder : null;

        if (container.__ngdSortable) container.__ngdSortable();   // detach previous

        const items = () => [...container.querySelectorAll(itemSel)];
        let dragging = null, moved = false, pointerId = null;

        function onDown(e) {
            if (e.button != null && e.button !== 0) return;       // left / touch only
            // Never start a drag from a real control (upload box, delete, switch) — let it click.
            if (cancelSel && e.target.closest(cancelSel)) return;
            const start = handleSel ? e.target.closest(handleSel) : e.target.closest(itemSel);
            if (!start) return;
            const item = start.closest(itemSel);
            if (!item || !container.contains(item)) return;

            dragging = item; moved = false; pointerId = e.pointerId;
            item.classList.add('ngd-dragging');
            document.body.classList.add('ngd-dragging-active');
            try { start.setPointerCapture(e.pointerId); } catch (_) {}
            document.addEventListener('pointermove', onMove);
            document.addEventListener('pointerup', onUp);
            document.addEventListener('pointercancel', onUp);
            e.preventDefault();
        }

        function onMove(e) {
            if (!dragging || e.pointerId !== pointerId) return;
            e.preventDefault();
            const target = targetUnder(e.clientX, e.clientY);
            if (!target || target === dragging) return;
            const r = target.getBoundingClientRect();
            const before = axis === 'x'
                ? (e.clientX < r.left + r.width / 2)
                : (e.clientY < r.top + r.height / 2);
            container.insertBefore(dragging, before ? target : target.nextSibling);
            moved = true;
        }

        // The sortable item under the pointer (ignoring the one being dragged).
        function targetUnder(x, y) {
            const el = document.elementFromPoint(x, y);
            const item = el && el.closest(itemSel);
            return item && container.contains(item) && item !== dragging ? item : null;
        }

        function onUp(e) {
            if (e && pointerId != null && e.pointerId !== pointerId) return;
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onUp);
            document.removeEventListener('pointercancel', onUp);
            document.body.classList.remove('ngd-dragging-active');
            const el = dragging, didMove = moved;
            if (el) el.classList.remove('ngd-dragging');
            dragging = null; pointerId = null;
            if (didMove && onReorder) onReorder(items(), el);
        }

        container.addEventListener('pointerdown', onDown);
        container.__ngdSortable = function () {
            container.removeEventListener('pointerdown', onDown);
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onUp);
            document.removeEventListener('pointercancel', onUp);
            delete container.__ngdSortable;
        };
    }

    window.ngdSortable = ngdSortable;
})();
