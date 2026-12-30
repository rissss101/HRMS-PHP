{{-- New on request (2026-12-22), not in Java: the "Reporting Structure" tab of User Management. Who reports to whom, and who decides
     each person's leave, claims and trips (ApproverRules). Superadmin changes supervisors and roles; HR Admin sees it read-only.
     Tidied on request: one table with fixed columns (departments are header rows), count cards that filter, one toolbar. --}}
@extends('layouts.admin')

@php
    $active = collect($people)->where('active', true);
    $kind = fn ($p) => $p['ceoTier'] ? 'ceo' : ($p['managerId'] === null ? 'unassigned' : 'assigned');
    $cards = [
        ['all', 'All staff', $active->count(), 'groups', 'Every active account'],
        ['assigned', 'Has a supervisor', $active->filter(fn ($p) => $kind($p) === 'assigned')->count(), 'supervisor_account', 'Their supervisor decides'],
        ['unassigned', 'No supervisor', $active->filter(fn ($p) => $kind($p) === 'unassigned')->count(), 'person_off', 'The CEO decides'],
        ['attention', 'Needs attention', $active->filter(fn ($p) => $p['warnings'] !== [])->count(), 'warning', 'Loops or supervisor problems'],
    ];
    $columns = $isSuperAdmin ? 7 : 6;
@endphp

@section('content')
@include('partials.admin.toast', ['toastMsg' => $adminError ?? $adminSuccess, 'toastType' => $adminError !== null ? 'error' : 'success'])

<div class="max-w-7xl mx-auto">
    <x-admin.page-header :title="$isSuperAdmin ? 'User Management' : 'Employee Directory'" :icon="$isSuperAdmin ? 'manage_accounts' : 'badge'"
        :subtitle="$isSuperAdmin
            ? 'Who reports to whom, and who decides each person\'s leave, claims and trips. The CEO\'s own requests are decided by the HR Admin.'
            : 'Who reports to whom, and who decides each person\'s leave, claims and trips. Read-only: only a Superadmin can change it.'" />

    @include('admin.partials.users-switch', ['current' => 'structure'])

    <!-- Count cards: click one to filter the table -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" role="group" aria-label="Filter the reporting structure">
        @foreach ($cards as [$key, $label, $n, $icon, $note])
        <button type="button" data-kind="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}"
                class="struct-card adm-kpi {{ $key === 'all' ? 'adm-kpi-on' : '' }}">
            <div class="flex items-start justify-between gap-2">
                <span class="kpi-label text-[11px] font-bold uppercase tracking-wider text-gray-500">{{ $label }}</span>
                <span class="kpi-icon material-symbols-outlined text-[20px] {{ $key === 'attention' && $n > 0 ? 'text-amber-500' : 'text-gray-400' }}" aria-hidden="true">{{ $icon }}</span>
            </div>
            <p class="mt-2 text-xl font-extrabold text-gray-900">{{ $n }}</p>
            <p class="mt-0.5 text-[11px] text-gray-400 truncate" title="{{ $note }}">{{ $note }}</p>
        </button>
        @endforeach
    </div>

    <div class="flex items-center gap-2 mb-3">
        <span class="material-symbols-outlined icon-filled text-primary text-[20px]" aria-hidden="true">account_tree</span>
        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Reporting lines</h2>
        <span class="text-xs font-semibold text-gray-500 ml-auto" id="structCount" aria-live="polite"></span>
    </div>

    <div class="adm-card overflow-hidden">
        <!-- Toolbar -->
        <div class="flex flex-col md:flex-row md:items-end gap-3 px-5 py-4 border-b border-gray-100 bg-gray-50/60">
            <div class="flex-1 max-w-sm">
                <label for="structSearch" class="adm-label mb-1.5"><span class="material-symbols-outlined icon-filled text-primary text-[15px]">search</span>Search</label>
                <input type="search" id="structSearch" placeholder="Name, email or supervisor" class="adm-input" />
            </div>
            <div class="md:w-56">
                <label for="structDept" class="adm-label mb-1.5"><span class="material-symbols-outlined icon-filled text-primary text-[15px]">corporate_fare</span>Department</label>
                <select id="structDept" class="adm-input">
                    <option value="">All departments</option>
                    @foreach ($groups->keys() as $dept)
                    <option value="{{ $dept }}">{{ $dept }}</option>
                    @endforeach
                </select>
            </div>
            <label class="inline-flex items-center gap-2 text-xs font-semibold text-gray-700 cursor-pointer md:ml-auto md:pb-2.5">
                <input type="checkbox" id="structDisabled" class="rounded border-gray-300 text-primary focus:ring-primary" />
                Show disabled accounts
            </label>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full table-fixed min-w-[900px] m-cards" id="structTable">
                <colgroup>
                    <col class="w-[25%]" />
                    <col class="w-[11%]" />
                    <col class="w-[19%]" />
                    <col class="w-[19%]" />
                    <col class="w-[8%]" />
                    <col class="w-[18%]" />
                    @if ($isSuperAdmin)<col class="w-[116px]" />@endif
                </colgroup>
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="adm-th">Staff</th>
                        <th class="adm-th">Role</th>
                        <th class="adm-th">Reports to</th>
                        <th class="adm-th" title="Who approves or rejects their leave, claims and trips">Decided by</th>
                        <th class="adm-th text-center">Team</th>
                        <th class="adm-th">Status</th>
                        @if ($isSuperAdmin)<th class="adm-th text-right">Action</th>@endif
                    </tr>
                </thead>
                @foreach ($groups as $dept => $rows)
                <tbody class="struct-group divide-y divide-gray-100 border-b border-gray-200" data-dept="{{ $dept }}">
                    <tr class="bg-red-50/40">
                        <th colspan="{{ $columns }}" scope="colgroup" class="px-5 py-2.5 text-left">
                            <span class="inline-flex items-center gap-2 text-xs font-bold text-gray-900 uppercase tracking-wide">
                                <span class="material-symbols-outlined icon-filled text-primary text-[18px]" aria-hidden="true">corporate_fare</span>
                                {{ $dept }}
                                <span class="struct-group-count adm-badge adm-badge-gray"></span>
                            </span>
                        </th>
                    </tr>
                    @foreach ($rows as $p)
                    @php
                        $rowKind = $kind($p);
                        $reason = match ($rowKind) { 'ceo' => 'CEO application', 'unassigned' => 'No supervisor', default => 'Supervisor' };
                    @endphp
                    <tr class="struct-row hover:bg-gray-50 {{ $p['active'] ? '' : 'hidden' }}" data-id="{{ $p['id'] }}" data-kind="{{ $rowKind }}"
                        data-active="{{ $p['active'] ? '1' : '0' }}" data-attention="{{ $p['warnings'] !== [] ? '1' : '0' }}"
                        data-search="{{ mb_strtolower($p['name'].' '.$p['email'].' '.($p['managerName'] ?? '')) }}">
                        <td class="adm-td">
                            <div class="flex items-center gap-3 min-w-0 {{ $p['active'] ? '' : 'opacity-60' }}">
                                <div class="adm-avatar">{{ strtoupper(mb_substr($p['name'], 0, 1)) }}</div>
                                <div class="min-w-0">
                                    <p class="font-bold text-gray-900 truncate" title="{{ $p['name'] }}">{{ $p['name'] }}</p>
                                    <p class="text-[11px] text-gray-500 truncate" title="{{ $p['email'] }}">{{ $p['email'] }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="adm-td">
                            <p class="font-semibold text-gray-800 truncate" title="{{ $p['role'] }}">{{ $p['role'] }}</p>
                        </td>
                        <td class="adm-td">
                            @if ($p['managerId'] !== null)
                                <p class="font-semibold text-gray-900 truncate" title="{{ $p['managerName'] ?? '' }}">{{ $p['managerName'] ?? 'Unknown (#'.$p['managerId'].')' }}</p>
                                <p class="text-[11px] text-gray-500 truncate" title="{{ implode(' → ', $p['chain']) }}">
                                    {{ count($p['chain']) > 1 ? 'then '.implode(' → ', array_slice($p['chain'], 1)) : 'Top of the line' }}
                                </p>
                            @else
                                <p class="font-semibold text-gray-400">No supervisor</p>
                                <p class="text-[11px] text-gray-400">{{ $rowKind === 'ceo' ? 'Top of the structure' : 'Not assigned yet' }}</p>
                            @endif
                        </td>
                        <td class="adm-td">
                            <p class="font-semibold text-gray-900 truncate" title="{{ $p['decider'] }}">{{ $p['decider'] }}</p>
                            <p class="text-[11px] text-gray-500 truncate">
                                {{ $reason }}@if ($p['pending'] > 0) · <span class="font-bold text-amber-700">{{ $p['pending'] }} waiting</span>@endif
                            </p>
                        </td>
                        <td class="adm-td text-center font-bold text-gray-900 tabular-nums">{{ $p['reports'] ?: '—' }}</td>
                        <td class="adm-td">
                            <div class="flex flex-col items-start gap-1">
                                @unless ($p['active'])<span class="adm-badge adm-badge-gray normal-case tracking-normal">Disabled</span>@endunless
                                @forelse ($p['warnings'] as [$tint, $text])
                                    <span class="adm-badge adm-badge-{{ $tint }} normal-case tracking-normal whitespace-normal rounded-md leading-snug py-1 text-left"><span class="material-symbols-outlined text-[13px] shrink-0">warning</span><span>{{ $text }}</span></span>
                                @empty
                                    @if ($p['active'])<span class="adm-badge adm-badge-green normal-case tracking-normal"><span class="material-symbols-outlined text-[13px]">check</span>OK</span>@endif
                                @endforelse
                            </div>
                        </td>
                        @if ($isSuperAdmin)
                        <td class="adm-td text-right">
                            <button type="button" class="adm-btn adm-btn-sm adm-btn-secondary" onclick="openReportingDialog({{ $p['id'] }})"
                                    title="Change the supervisor or role of {{ $p['name'] }}">
                                <span class="material-symbols-outlined text-[16px]">edit</span>
                                Change
                            </button>
                        </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
                @endforeach
            </table>
        </div>

        <div id="structEmpty" class="hidden px-5 py-12 text-center">
            <span class="material-symbols-outlined text-[40px] text-gray-300">person_search</span>
            <p class="mt-2 text-sm text-gray-500">Nobody matches these filters.</p>
        </div>
    </div>
</div>

@if ($isSuperAdmin)
<!-- Change dialog -->
<div id="reportingDialog" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="reportingTitle">
    <div class="absolute inset-0 bg-gray-900/50" onclick="closeReportingDialog()"></div>
    <form method="POST" action="{{ route('admin.users.structure.update') }}" class="relative adm-card w-full max-w-lg overflow-hidden" id="reportingForm">
        @csrf
        <input type="hidden" name="userId" id="rdUserId" />
        <input type="hidden" name="shownManagerId" id="rdShownManager" />
        <div class="adm-card-header">
            <h2 id="reportingTitle" class="adm-card-title flex-1 flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">account_tree</span>
                <span id="rdTitle">Change reporting line</span>
            </h2>
            <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" onclick="closeReportingDialog()" aria-label="Close">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>
        <div class="px-5 py-4 space-y-4">
            <div>
                <label for="rdRole" class="adm-label mb-1.5"><span class="material-symbols-outlined icon-filled text-primary text-[15px]">badge</span>Role</label>
                <select name="roleId" id="rdRole" class="adm-input">
                    @foreach ($roles as $role)
                    <option value="{{ $role->id }}">{{ $role->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="rdManager" class="adm-label mb-1.5"><span class="material-symbols-outlined icon-filled text-primary text-[15px]">supervisor_account</span>Reports to</label>
                <select name="managerId" id="rdManager" class="adm-input"></select>
                <p class="text-[11px] text-gray-500 mt-1">Only active staff are listed. People who already report to this person are left out, so no loop can be made.</p>
            </div>
            <div id="rdPreview" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs text-gray-800 space-y-1" aria-live="polite"></div>
        </div>
        <div class="flex justify-end gap-2 px-5 py-4 border-t border-gray-100 bg-gray-50/60">
            <button type="button" class="adm-btn adm-btn-secondary" onclick="closeReportingDialog()">Cancel</button>
            <button type="submit" class="adm-btn adm-btn-primary" id="rdSave">
                <span class="material-symbols-outlined text-[18px]">save</span>Save change
            </button>
        </div>
    </form>
</div>
@endif
@endsection

@push('head')
<style>
    /* Seven columns: tighter inner padding, outer edges in line with the toolbar. */
    #structTable th, #structTable td { padding-left: .75rem; padding-right: .75rem; }
    #structTable th:first-child, #structTable td:first-child { padding-left: 1.25rem; }
    #structTable th:last-child, #structTable td:last-child { padding-right: 1.25rem; }
</style>
@endpush

@push('scripts')
<script>
    (function () {
        var groups = Array.prototype.slice.call(document.querySelectorAll('.struct-group'));
        var cards = Array.prototype.slice.call(document.querySelectorAll('.struct-card'));
        var search = document.getElementById('structSearch'), dept = document.getElementById('structDept');
        var disabled = document.getElementById('structDisabled');
        var kind = 'all';

        function apply() {
            var q = (search.value || '').toLowerCase().trim(), shownAll = 0, total = 0;
            groups.forEach(function (g) {
                var shown = 0, deptOk = !dept.value || g.dataset.dept === dept.value;
                g.querySelectorAll('.struct-row').forEach(function (row) {
                    if (row.dataset.active === '1') total++;
                    var ok = deptOk && (disabled.checked || row.dataset.active === '1')
                        && (kind === 'all' || (kind === 'attention' ? row.dataset.attention === '1' : row.dataset.kind === kind))
                        && (!q || row.dataset.search.indexOf(q) !== -1);
                    row.classList.toggle('hidden', !ok);
                    if (ok) shown++;
                });
                g.classList.toggle('hidden', shown === 0);
                g.querySelector('.struct-group-count').textContent = shown;
                shownAll += shown;
            });
            document.getElementById('structTable').classList.toggle('hidden', shownAll === 0);
            document.getElementById('structEmpty').classList.toggle('hidden', shownAll > 0);
            document.getElementById('structCount').textContent = shownAll === total ? total + (total === 1 ? ' person' : ' people') : 'Showing ' + shownAll + ' of ' + total;
        }

        cards.forEach(function (card) {
            card.addEventListener('click', function () {
                kind = card.dataset.kind;
                cards.forEach(function (c) {
                    c.classList.toggle('adm-kpi-on', c === card);
                    c.setAttribute('aria-pressed', c === card ? 'true' : 'false');
                });
                apply();
            });
        });
        search.addEventListener('input', apply);
        dept.addEventListener('change', apply);
        disabled.addEventListener('change', apply);
        apply();
    })();
</script>
@if ($isSuperAdmin)
<script>
    var STRUCT = {
        people: {{ \Illuminate\Support\Js::from(collect($people)->map(fn ($p) => \Illuminate\Support\Arr::only($p, ['id', 'name', 'roleId', 'role', 'department', 'departmentId', 'active', 'managerId', 'pending', 'deptStaff', 'ceoTier', 'decider']))->values()) }},
        roles: {{ \Illuminate\Support\Js::from($roles->pluck('name', 'id')) }},
        ceoId: {{ \Illuminate\Support\Js::from(app(\App\Services\ApproverRules::class)->ceoUserId()) }},
        ceoName: {{ \Illuminate\Support\Js::from($ceoName) }}
    };
    var byId = {};
    STRUCT.people.forEach(function (p) { byId[p.id] = p; });
    var current = null;

    function isCeoTier(roleId) {
        return Number(roleId) === 4 || /^(CEO|Boss|CEO\/Boss|Boss\/Supervisor)$/i.test(String(STRUCT.roles[roleId] || '').trim());
    }
    function nameOf(id) { return id && byId[id] ? byId[id].name : null; }
    // Everyone who reports to this person, directly or further down: they cannot become the supervisor (no loops).
    function below(id) {
        var out = {}, grew = true;
        while (grew) {
            grew = false;
            STRUCT.people.forEach(function (p) {
                if (p.managerId && (p.managerId === id || out[p.managerId]) && !out[p.id] && p.id !== id) { out[p.id] = true; grew = true; }
            });
        }
        return out;
    }
    function decider(p, roleId, managerId) {
        if (isCeoTier(roleId) || p.id === STRUCT.ceoId) return 'the HR Admin';
        if (managerId) return nameOf(managerId);
        return STRUCT.ceoName ? STRUCT.ceoName + ' (CEO)' : 'the HR Admin';
    }

    function openReportingDialog(id) {
        var p = byId[id]; if (!p) return;
        current = p;
        document.getElementById('rdTitle').textContent = 'Change reporting line: ' + p.name;
        document.getElementById('rdUserId').value = p.id;
        document.getElementById('rdShownManager').value = p.managerId || '';
        document.getElementById('rdRole').value = String(p.roleId);

        var select = document.getElementById('rdManager'), skip = below(p.id);
        select.innerHTML = '';
        var none = document.createElement('option');
        none.value = ''; none.textContent = 'No supervisor (the CEO decides their requests)';
        select.appendChild(none);
        var depts = {};
        STRUCT.people.forEach(function (o) {
            if (o.id === p.id || skip[o.id] || !o.active) return;
            (depts[o.department] = depts[o.department] || []).push(o);
        });
        Object.keys(depts).sort().forEach(function (d) {
            var group = document.createElement('optgroup'); group.label = d;
            depts[d].forEach(function (o) {
                var opt = document.createElement('option');
                opt.value = o.id; opt.textContent = o.name + ' · ' + o.role;
                group.appendChild(opt);
            });
            select.appendChild(group);
        });
        select.value = p.managerId ? String(p.managerId) : '';
        if (p.managerId && select.value !== String(p.managerId)) {
            // their current supervisor is disabled: show it, so leaving the field alone changes nothing
            var keep = document.createElement('option');
            keep.value = p.managerId; keep.textContent = (nameOf(p.managerId) || 'Unknown') + ' (current, disabled)';
            select.insertBefore(keep, select.children[1]); select.value = String(p.managerId);
        }
        preview();
        document.getElementById('reportingDialog').classList.remove('hidden');
        document.getElementById('rdRole').focus();
    }
    function closeReportingDialog() {
        document.getElementById('reportingDialog').classList.add('hidden');
        current = null;
    }

    function preview() {
        var p = current; if (!p) return;
        var roleId = Number(document.getElementById('rdRole').value);
        var managerId = document.getElementById('rdManager').value ? Number(document.getElementById('rdManager').value) : null;
        var lines = [], changed = false;
        var becomesHod = roleId === 2 && p.roleId !== 2;
        if (roleId !== p.roleId) {
            changed = true;
            lines.push('Role: ' + p.role + ' → ' + STRUCT.roles[roleId] + '.');
            if (becomesHod) {
                lines.push('As head of department, the ' + p.deptStaff + ' active staff of ' + p.department + ' will report to them'
                    + (managerId === p.managerId ? ', and the CEO becomes their supervisor.' : '.'));
            } else if (p.roleId === 2 && !isCeoTier(roleId) && p.managerId) {
                lines.push('The people who report to them move to ' + p.department + '\'s other head of department, or to the CEO.');
            }
        }
        // a new head of department gets the CEO as supervisor unless another one is chosen here
        var effective = (becomesHod && managerId === p.managerId && STRUCT.ceoId !== p.id) ? STRUCT.ceoId : managerId;
        if (managerId !== p.managerId) {
            changed = true;
            lines.push('Reports to: ' + (nameOf(p.managerId) || 'nobody') + ' → ' + (nameOf(managerId) || 'nobody') + '.');
        }
        var before = p.decider, after = decider(p, roleId, effective);
        lines.push('Their requests will be decided by <strong>' + escapeHtml(after) + '</strong>.');
        if (p.pending > 0 && after !== before && !(after === 'the HR Admin' && before === 'HR Admin')) {
            lines.push(p.pending + ' waiting ' + (p.pending === 1 ? 'request moves' : 'requests move') + ' from ' + escapeHtml(before) + ' to ' + escapeHtml(after) + '.');
        }
        if (!changed) lines = ['Nothing changed yet.'];
        document.getElementById('rdPreview').innerHTML = lines.map(function (l) { return '<p>' + (l.indexOf('<strong>') === -1 ? escapeHtml(l) : l) + '</p>'; }).join('');
        document.getElementById('rdSave').disabled = !changed;
        document.getElementById('rdSave').classList.toggle('opacity-50', !changed);
    }
    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }
    document.getElementById('rdRole').addEventListener('change', preview);
    document.getElementById('rdManager').addEventListener('change', preview);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && current) closeReportingDialog(); });
</script>
@endif
@endpush
