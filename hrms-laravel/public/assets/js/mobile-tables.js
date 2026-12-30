/*
 * mobile-tables.js: labels for tables shown as cards on phones (new on request, 29 Dec 2026).
 *
 * A table with the class "m-cards" is drawn as one card per row below 768px (assets/css/mobile.css). This script copies
 * each column heading into the cells' data-label, so every value in a card says what it is, and marks:
 *   - the card title: the column whose <th> has data-m="title", else the first column (td.m-title);
 *   - the buttons: a column headed Action / Actions / Manage, or marked data-m="actions" (td.m-actions);
 *   - a column left out on phones: data-m="hide" (td.m-hide);
 *   - a cell holding only a select box (td.m-check) and a cell spanning several columns (td.m-full).
 * A <td> can carry its own data-label / data-m instead. Rows that the page's scripts add later are labelled too.
 * A table with the class "m-slim" stays a table on phones, with only the columns marked data-m="hide" left out.
 * It only adds attributes and classes that mobile.css uses inside its phone media query: the desktop table is unchanged.
 */
(function (w, d) {
    'use strict';

    function headings(table) {
        var head = table.tHead, row = head && head.rows[head.rows.length - 1], out = [], titleAt = -1;
        if (!row) return { cols: out, titleAt: 0 };
        for (var i = 0; i < row.cells.length; i++) {
            var th = row.cells[i], copy = th.cloneNode(true), span = th.colSpan || 1;
            Array.prototype.forEach.call(copy.querySelectorAll('.material-symbols-outlined, .material-icons, select, input, button, .m-no-label'), function (x) { x.remove(); });
            var text = th.hasAttribute('data-label') ? th.getAttribute('data-label') : copy.textContent.replace(/\s+/g, ' ').replace(/[:\s]+$/, '').trim();
            var role = th.getAttribute('data-m') || '';
            if (!role && /^(actions?|manage)$/i.test(text)) role = 'actions';
            if (th.querySelector('input, select')) { th.classList.add('m-has-control'); table.classList.add('m-keephead'); }
            if (role === 'title' && titleAt < 0) titleAt = out.length;
            for (var k = 0; k < span; k++) out.push({ text: text, role: role });
        }
        return { cols: out, titleAt: titleAt };
    }

    function label(table) {
        var h = headings(table);
        Array.prototype.forEach.call(table.tBodies, function (body) {
            Array.prototype.forEach.call(body.rows, function (tr) {
                var col = 0, titled = false, cells = tr.cells;
                if (cells.length === 1 && (cells[0].colSpan || 1) > 1) tr.classList.add('m-plain');
                for (var i = 0; i < cells.length; i++) {
                    var td = cells[i], at = col, info = h.cols[at] || { text: '', role: '' };
                    col += td.colSpan || 1;
                    if ((td.colSpan || 1) > 1) { td.classList.add('m-full'); continue; }
                    if (!td.hasAttribute('data-label')) td.setAttribute('data-label', info.text);
                    var role = td.getAttribute('data-m') || info.role;
                    var onlyBox = !role && td.querySelector('input[type=checkbox]') && td.textContent.trim() === '';
                    if (onlyBox) { td.classList.add('m-check'); continue; }
                    if (!role && !titled && (h.titleAt < 0 ? true : at === h.titleAt)) role = 'title';
                    if (role === 'title') { if (titled) role = ''; else titled = true; }
                    if (role) td.classList.add('m-' + role);
                }
            });
        });
    }

    var queued = false;
    function labelAll() {
        queued = false;
        Array.prototype.forEach.call(d.querySelectorAll('table.m-cards, table.m-slim'), label);
    }
    function queue() { if (!queued) { queued = true; (w.requestAnimationFrame || setTimeout)(labelAll); } }

    function start() {
        labelAll();
        if (!w.MutationObserver) return;
        // Rows added or replaced by the page's own scripts (filters, AJAX lists): only changes to a table's rows count.
        new MutationObserver(function (changes) {
            for (var i = 0; i < changes.length; i++) {
                var t = changes[i].target;
                if (t.nodeType === 1 && (t.closest ? t.closest('table.m-cards, table.m-slim') : null) && /^(TBODY|TABLE|THEAD|TR)$/.test(t.tagName)) { queue(); return; }
                var added = changes[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    var n = added[j];
                    if (n.nodeType === 1 && (n.matches('table.m-cards, table.m-slim, tr, tbody') || n.querySelector('table.m-cards, table.m-slim'))) { queue(); return; }
                }
            }
        }).observe(d.body, { childList: true, subtree: true });
    }

    /*
     * "Show more" for long lists on phones: a container with data-m-more="15" shows its first 15 items, then a button
     * that shows 15 more each time. Hidden items only get the class m-more-hidden, which mobile.css hides on phones
     * only, so nothing changes on a desktop and the PDF exports (which read the rows themselves) still get every row.
     */
    var PHONE = w.matchMedia ? w.matchMedia('(max-width: 767px)') : null;
    function showMore(box) {
        var step = parseInt(box.getAttribute('data-m-more'), 10) || 15;
        var items = Array.prototype.filter.call(box.children, function (c) { return !c.classList.contains('m-more-btn'); });
        if (items.length <= step) return;
        var shown = step, btn = d.createElement('button');
        btn.type = 'button';
        btn.className = 'm-more-btn';
        function draw() {
            items.forEach(function (c, i) { c.classList.toggle('m-more-hidden', i >= shown); });
            var left = items.length - shown;
            btn.textContent = 'Show more (' + left + ' more)';
            btn.hidden = left <= 0;
        }
        btn.addEventListener('click', function () { shown += step; draw(); });
        box.appendChild(btn);
        draw();
    }
    function startShowMore() {
        if (!PHONE || !PHONE.matches) return;
        Array.prototype.forEach.call(d.querySelectorAll('[data-m-more]'), showMore);
    }

    function boot() { start(); startShowMore(); }
    if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', boot); else boot();
    w.mobileTablesRefresh = labelAll;
})(window, document);
