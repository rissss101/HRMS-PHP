{{-- Replaces: hrms-java/HRMS/web/admin/user-management.jsp (web/user-management.jsp only forwarded here) and the staff table of
     web/admin/dashboard.jsp. Tidied on request (2026-12-22): one staff table for both admin roles. --}}
@extends('layouts.admin')

@php
    $returnUrl = route('admin.users.index');
    $role = $isSuperAdmin ? 'Superadmin' : ($isHrAdmin ? 'HR Admin' : 'User');
    $hire = function ($date) {
        if (! $date) return '—';
        try { return \Illuminate\Support\Carbon::parse($date)->format('j M Y'); } catch (\Throwable) { return $date; }
    };
@endphp

@section('content')
@include('partials.admin.toast', ['toastMsg' => $adminError ?? $adminSuccess, 'toastType' => $adminError !== null ? 'error' : 'success'])

<div class="max-w-7xl mx-auto">
    <x-admin.page-header :title="$isSuperAdmin ? 'User Management' : 'Employee Directory'" :icon="$isSuperAdmin ? 'manage_accounts' : 'badge'"
        :subtitle="$isSuperAdmin
            ? 'Every staff account. Enable or disable access here; new registrations are approved under Activations.'
            : 'Every staff account, read-only. Only a Superadmin can enable or disable accounts.'">
        @if ($isSuperAdmin)
            <a href="{{ route('admin.activations') }}" class="adm-btn adm-btn-primary">
                <span class="material-symbols-outlined text-[18px]">how_to_reg</span>
                Activations
                @if ($awaitingCount > 0)<span class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full bg-white text-primary text-[11px] font-extrabold" title="Waiting for approval">{{ $awaitingCount }}</span>@endif
            </a>
        @else
            <a href="{{ url('/UploadPayslips') }}" id="btnBulkDistributionLink" class="adm-btn adm-btn-secondary">
                <span class="material-symbols-outlined text-[18px]">dynamic_feed</span>
                Bulk Distribution
            </a>
            <button type="button" onclick="openUploadPayslipModal()" id="btnOpenUploadPayslipModal" class="adm-btn adm-btn-primary">
                <span class="material-symbols-outlined text-[18px]">upload_file</span>
                Upload Payslip
            </button>
        @endif
    </x-admin.page-header>

    @include('admin.partials.users-switch', ['current' => 'accounts'])

    <!-- Count cards: click one to filter the table by status -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="statusTabs" role="group" aria-label="Filter by status">
        @foreach ([
            ['all', 'Total staff', $totalEmp, 'groups', 'Every account'],
            ['ENABLED', 'Active', $activeCount, 'how_to_reg', 'Can sign in'],
            ['DISABLED', 'Disabled', $inactiveCount, 'person_off', 'Cannot sign in'],
            ['PENDING', 'Pending registration', $pendingCount, 'hourglass_top', 'Not activated yet'],
        ] as [$key, $label, $n, $icon, $note])
        <button type="button" data-status="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}"
                class="status-tab adm-kpi {{ $key === 'all' ? 'adm-kpi-on' : '' }}">
            <div class="flex items-start justify-between gap-2">
                <span class="kpi-label text-[11px] font-bold uppercase tracking-wider text-gray-500">{{ $label }}</span>
                <span class="kpi-icon material-symbols-outlined text-[20px] text-gray-400" aria-hidden="true">{{ $icon }}</span>
            </div>
            <p class="mt-2 text-xl font-extrabold text-gray-900">{{ $n }}</p>
            <p class="mt-0.5 text-[11px] text-gray-400">{{ $note }}</p>
        </button>
        @endforeach
    </div>

    <div class="flex items-center gap-2 mb-3">
        <span class="material-symbols-outlined icon-filled text-primary text-[20px]" aria-hidden="true">group</span>
        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Staff accounts</h2>
        <span class="text-xs font-semibold text-gray-500 ml-auto" id="userCountLabel" aria-live="polite">{{ $totalEmp }} {{ $totalEmp === 1 ? 'person' : 'people' }}</span>
    </div>

    <div class="adm-card overflow-hidden">
        <!-- Search and department -->
        <div class="flex flex-col sm:flex-row sm:items-end gap-3 px-5 py-4 border-b border-gray-100 bg-gray-50/60">
            <div class="flex-1 max-w-sm">
                <label for="userSearch" class="adm-label mb-1.5"><span class="material-symbols-outlined icon-filled text-primary text-[15px]">search</span>Search</label>
                <input type="search" id="userSearch" placeholder="Name or email" class="adm-input" />
            </div>
            <div class="sm:w-56">
                <label for="deptFilter" class="adm-label mb-1.5"><span class="material-symbols-outlined icon-filled text-primary text-[15px]">corporate_fare</span>Department</label>
                <select id="deptFilter" class="adm-input">
                    <option value="">All departments</option>
                    @foreach ($departments as $dept)
                    <option value="{{ $dept }}">{{ $dept }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full m-cards" id="userTable">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="adm-th">Employee</th>
                        <th class="adm-th">Role</th>
                        <th class="adm-th">Department</th>
                        <th class="adm-th">Hire date</th>
                        <th class="adm-th">Status</th>
                        <th class="adm-th text-right" data-m="actions">{{ $isSuperAdmin ? 'Actions' : '' }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($empList as $emp)
                    @php
                        $status = $emp->registration !== null ? 'PENDING' : strtoupper((string) $emp->account_status);
                        [$badgeCss, $badgeText] = match (true) {
                            $emp->registration === 'AWAITING_APPROVAL' => ['adm-badge-amber', 'Awaiting approval'],
                            $emp->registration === 'LINK_SENT' => ['adm-badge-blue', 'Link sent'],
                            $status === 'ENABLED' => ['adm-badge-green', 'Active'],
                            $status === 'DISABLED' => ['adm-badge-red', 'Disabled'],
                            default => ['adm-badge-gray', $emp->account_status ?? 'Unknown'],
                        };
                    @endphp
                    <tr class="user-row hover:bg-gray-50" data-status="{{ $status }}" data-dept="{{ $emp->dept_name }}"
                        data-name="{{ mb_strtolower((string) $emp->full_name) }}" data-email="{{ mb_strtolower((string) $emp->email) }}">
                        <td class="adm-td">
                            <div class="flex items-center gap-3">
                                <div class="adm-avatar">{{ strtoupper(mb_substr((string) $emp->full_name, 0, 1)) }}</div>
                                <div class="min-w-0">
                                    <p class="font-bold text-gray-900 truncate">{{ $emp->full_name ?? '—' }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ $emp->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="adm-td whitespace-nowrap font-semibold text-gray-800">{{ $emp->role_name ?? '—' }}</td>
                        <td class="adm-td">{{ $emp->dept_name ?? '—' }}</td>
                        <td class="adm-td whitespace-nowrap text-gray-500">{{ $hire($emp->hire_date) }}</td>
                        <td class="adm-td"><span class="adm-badge {{ $badgeCss }}"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>{{ $badgeText }}</span></td>
                        <td class="adm-td text-right whitespace-nowrap">
                            @if ($role === 'Superadmin')
                                @if ($emp->registration !== null)
                                    <a href="{{ route('admin.activations') }}#section-{{ $emp->registration === 'LINK_SENT' ? 'link-sent' : 'awaiting' }}" class="adm-btn adm-btn-sm adm-btn-secondary">
                                        Review
                                        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                                    </a>
                                @else
                                    @if ($emp->has_authenticator)
                                    <form method="POST" action="{{ route('admin.users.authenticator.reset') }}" class="inline m-0">
                                        @csrf
                                        <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                        <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
                                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-secondary" title="For a lost or new phone"
                                                onclick="return confirm({{ \Illuminate\Support\Js::from('Reset the authenticator of '.$emp->full_name.'? The app on their old phone stops working, and they scan a new QR code at their next sign-in.') }});">
                                            <span class="material-symbols-outlined text-[16px]">phonelink_erase</span>
                                            Reset authenticator
                                        </button>
                                    </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.users.toggle') }}" class="inline m-0">
                                        @csrf
                                        <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                        <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
                                        @if ($status === 'ENABLED')
                                        <input type="hidden" name="status" value="INACTIVE" />
                                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-danger"
                                                onclick="return confirm({{ \Illuminate\Support\Js::from('Disable the account of '.$emp->full_name.'? They will no longer be able to sign in.') }});">
                                            <span class="material-symbols-outlined text-[16px]">block</span>
                                            Disable
                                        </button>
                                        @else
                                        <input type="hidden" name="status" value="ACTIVE" />
                                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-secondary"
                                                onclick="return confirm({{ \Illuminate\Support\Js::from('Enable the account of '.$emp->full_name.'? They will be able to sign in again.') }});">
                                            <span class="material-symbols-outlined text-[16px] text-emerald-600">check_circle</span>
                                            Enable
                                        </button>
                                        @endif
                                    </form>
                                @endif
                            @else
                                <button type="button" class="adm-btn adm-btn-sm adm-btn-secondary"
                                        onclick="openUploadPayslipModal({{ \Illuminate\Support\Js::from((string) $emp->id) }})"
                                        title="Upload payslip for {{ $emp->full_name ?? 'employee' }}">
                                    <span class="material-symbols-outlined text-[16px]">upload_file</span>
                                    Payslip
                                </button>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>

            <div id="noResults" class="{{ count($empList) === 0 ? '' : 'hidden' }} px-5 py-12 text-center">
                <span class="material-symbols-outlined text-[40px] text-gray-300">person_search</span>
                <p class="mt-2 text-sm text-gray-500">{{ count($empList) === 0 ? 'No staff accounts yet.' : 'Nobody matches these filters.' }}</p>
            </div>
        </div>
    </div>
</div>

@if (! $isSuperAdmin)
@include('admin.partials.payslip-modal', ['employees' => $empList])
@endif
@endsection

@push('scripts')
<script>
    (function () {
        var rows = Array.prototype.slice.call(document.querySelectorAll('.user-row'));
        var search = document.getElementById('userSearch');
        var dept = document.getElementById('deptFilter');
        var label = document.getElementById('userCountLabel');
        var empty = document.getElementById('noResults');
        var status = 'all';

        function apply() {
            var q = (search.value || '').toLowerCase().trim(), d = dept.value, shown = 0;
            rows.forEach(function (row) {
                var ok = (status === 'all' || row.dataset.status === status)
                    && (!d || row.dataset.dept === d)
                    && (!q || row.dataset.name.indexOf(q) !== -1 || row.dataset.email.indexOf(q) !== -1);
                row.style.display = ok ? '' : 'none';
                if (ok) shown++;
            });
            label.textContent = shown === rows.length ? rows.length + (rows.length === 1 ? ' person' : ' people') : 'Showing ' + shown + ' of ' + rows.length;
            if (rows.length) empty.classList.toggle('hidden', shown > 0);
        }

        document.querySelectorAll('.status-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                status = tab.dataset.status;
                document.querySelectorAll('.status-tab').forEach(function (t) {
                    var on = t === tab;
                    t.classList.toggle('adm-kpi-on', on);
                    t.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                apply();
            });
        });
        search.addEventListener('input', apply);
        dept.addEventListener('change', apply);
    })();
</script>
@endpush
