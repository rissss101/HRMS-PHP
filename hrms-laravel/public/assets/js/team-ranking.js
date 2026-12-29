// Team Ranking on the Team page. New on request (2026-12-28), no Java original. Page part: resources/views/team/_ranking.blade.php.
(function () {
    'use strict';
    const root = document.getElementById('teamRanking');
    if (!root) return;

    const el = (id) => document.getElementById(id);
    const type = el('rankingType'), time = el('rankingTime'), period = el('rankingPeriod'), by = el('rankingBy');
    const department = el('rankingDepartment'); // CEO and Superadmin only
    const bars = el('rankingBars'), state = el('rankingState'), detail = el('rankingDetail'), tip = el('rankingTip');
    const [year, month] = root.dataset.today.split('-').map(Number);
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    let data = null, selected = null, request = 0;

    // Names and remarks are always set as text, never as HTML.
    function make(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }

    /** The same periods as on Performance Summary, newest first. */
    function fillPeriods() {
        const list = [];
        if (time.value === 'YEARLY') {
            for (let y = year; y > year - 5; y--) list.push([String(y), String(y)]);
        } else if (time.value === 'QUARTERLY') {
            for (let y = year; y > year - 3; y--) {
                for (let q = y === year ? Math.ceil(month / 3) : 4; q >= 1; q--) list.push([y + '-Q' + q, 'Q' + q + ' ' + y]);
            }
        } else {
            for (let y = year; y > year - 2; y--) {
                for (let m = y === year ? month : 12; m >= 1; m--) list.push([y + '-' + String(m).padStart(2, '0'), MONTHS[m - 1] + ' ' + y]);
            }
        }
        period.replaceChildren(...list.map(([value, text]) => new Option(text, value)));
    }

    async function load() {
        const mine = ++request;
        el('rankingByField').classList.toggle('hidden', type.value !== 'LATE');
        bars.style.opacity = '.5'; // the old bars stay until the new ones are there
        try {
            const query = new URLSearchParams({ type: type.value, filterType: time.value, dateTarget: period.value, rankBy: by.value });
            if (department && department.value) query.set('department', department.value);
            const response = await fetch(root.dataset.url + '?' + query, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const body = await response.json().catch(() => ({}));
            if (mine !== request) return; // a newer choice was made meanwhile
            if (!response.ok) throw new Error(response.status === 401 ? 'Session expired. Please log in again.' : body.error);
            data = body;
            show();
        } catch (error) {
            if (mine !== request) return;
            data = null;
            message(error instanceof TypeError || !error.message ? 'Could not load the ranking. Please try again.' : error.message);
        } finally {
            if (mine === request) bars.style.opacity = '';
        }
    }

    function message(text) {
        state.textContent = text;
        state.classList.remove('hidden');
        bars.classList.add('hidden');
        el('rankingLegend').classList.add('hidden');
        detail.classList.add('hidden');
    }

    function show() {
        const top = data.rows.length ? data.rows[0].value : 0;
        if (!data.rows.length) return message('No team members found.');
        if (top <= 0) return message(data.emptyText);

        const departments = new Set(data.rows.map((row) => row.department)).size > 1;
        bars.replaceChildren(...data.rows.map((row) => bar(row, top, departments)));
        const used = new Set(data.rows.flatMap((row) => row.parts.map((part) => part.code)));
        el('rankingLegend').classList.toggle('hidden', used.size === 0);
        el('rankingLegend').querySelectorAll('li').forEach((item) => item.classList.toggle('hidden', !used.has(item.dataset.code)));
        state.classList.add('hidden');
        bars.classList.remove('hidden');
        fitLabels();
        showDetail(false);
    }

    function bar(row, top, departments) {
        const button = make('button', 'rank-row');
        button.type = 'button';
        button.dataset.user = row.userId;
        button.setAttribute('aria-controls', 'rankingDetail');
        button.setAttribute('aria-label', `Rank ${row.rank}: ${row.name}, ${row.valueText}${row.note ? ', ' + row.note : ''}. Show details`);

        const name = make('span', 'flex items-center gap-3 min-w-0');
        name.append(make('span', 'w-9 shrink-0 text-sm font-bold text-gray-500 tabular-nums', '#' + row.rank));
        const texts = make('span', 'min-w-0');
        texts.append(make('span', 'block text-sm font-semibold text-gray-900 break-words', row.name));
        const small = [departments ? row.department : '', row.note].filter(Boolean).join(' · ');
        texts.append(make('span', 'block text-xs text-gray-500', small));
        name.append(texts);

        const plot = make('span', 'rank-plot');
        if (row.value > 0) {
            const line = make('span', 'rank-bar');
            line.style.width = `calc((100% - 7rem) * ${row.value / top})`;
            const parts = row.parts.length ? row.parts : [{ code: 'main', label: row.note, value: 1, text: row.valueText }];
            parts.forEach((part) => {
                const piece = make('span', 'rank-part');
                piece.style.background = `var(--rank-${part.code})`;
                piece.style.flexGrow = part.value;
                piece.dataset.code = part.code;
                piece.dataset.value = part.text;
                piece.dataset.label = `${row.name} · ${part.label}`;
                if (row.parts.length) piece.append(make('span', '', part.code + ' ' + part.value + (part.balance != null ? ' (' + part.balance + ')' : '')));
                line.append(piece);
            });
            plot.append(line);
        }
        plot.append(make('span', 'text-sm font-semibold text-gray-900 whitespace-nowrap', row.valueText));

        button.append(name, plot);
        button.addEventListener('click', () => {
            selected = selected === row.userId ? null : row.userId;
            showDetail(true);
        });
        const item = make('li');
        item.append(button);
        return item;
    }

    /** "AL 5 (13)" is written in a part only where it fits; the line under the name always has the used days. */
    function fitLabels() {
        bars.querySelectorAll('.rank-part > span').forEach((label) => {
            label.style.display = '';
            if (label.offsetWidth + 8 > label.parentNode.getBoundingClientRect().width) label.style.display = 'none';
        });
    }

    function showDetail(scroll) {
        const row = data && data.rows.find((r) => r.userId === selected);
        bars.querySelectorAll('.rank-row').forEach((b) => b.setAttribute('aria-expanded', String(!!row && Number(b.dataset.user) === selected)));
        detail.classList.toggle('hidden', !row);
        if (!row) return;

        el('rankingDetailName').textContent = row.name;
        el('rankingDetailInfo').textContent = `${data.typeLabel} · ${data.periodLabel} · Rank ${row.rank} of ${data.rows.length}`;
        const right = data.columns.findIndex((column) => column.startsWith('Amount'));
        const cell = (tag, text, i) => make(tag, 'py-3 px-lg align-top' + (i === right ? ' text-right tabular-nums' : ''), text);
        el('rankingDetailHead').replaceChildren(...data.columns.map((column, i) => cell('th', column, i)));
        el('rankingDetailBody').replaceChildren(...(row.records.length ? row.records : [null]).map((record) => {
            const line = make('tr');
            if (record) {
                line.append(...record.map((text, i) => cell('td', text || '—', i)));
            } else {
                const none = make('td', 'py-6 text-center text-secondary', 'No records in this period.');
                none.colSpan = data.columns.length;
                line.append(none);
            }
            return line;
        }));
        el('rankingDetailFoot').replaceChildren(...(row.records.length ? row.totals : []).map(([label, value]) => {
            // the total stands under the column it adds up
            const at = { CLAIM: 3, LEAVE: 3, LATE: 2 }[data.type];
            const line = make('tr');
            const first = cell('td', label);
            first.colSpan = at;
            const rest = make('td');
            rest.colSpan = data.columns.length - at - 1;
            line.append(first, cell('td', value, at), rest);
            return line;
        }));
        if (scroll) detail.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    bars.addEventListener('pointermove', (event) => {
        const piece = event.target.closest('.rank-part');
        tip.classList.toggle('hidden', !piece);
        if (!piece) return;
        tip.replaceChildren(make('span', 'block text-sm font-bold', piece.dataset.value), make('span', 'block text-gray-300', piece.dataset.label));
        tip.style.left = Math.min(event.clientX + 12, window.innerWidth - tip.offsetWidth - 8) + 'px';
        tip.style.top = Math.max(8, event.clientY - tip.offsetHeight - 10) + 'px';
    });
    bars.addEventListener('pointerleave', () => tip.classList.add('hidden'));
    window.addEventListener('scroll', () => tip.classList.add('hidden'), true); // the page or the list
    window.addEventListener('resize', fitLabels);

    el('rankingDetailClose').addEventListener('click', () => { selected = null; showDetail(false); });
    time.addEventListener('change', () => { fillPeriods(); load(); });
    [type, period, by, department].filter(Boolean).forEach((field) => field.addEventListener('change', load));
    fillPeriods();
    load();
})();
