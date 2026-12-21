{{-- Replaces: hrms-java/HRMS/web/admin/dashboard.jsp --}}
@extends('layouts.admin')

@php
    $toastMsg = $adminError ?? $adminSuccess;
    $toastType = $adminError !== null ? 'error' : 'success';
    $leaveCount = $ceoPendingLeaves->count();
    $claimCount = $ceoPendingClaims->count();
    $tripCount = $ceoPendingActivities->count();
@endphp

@section('content')
@if ($toastMsg !== null)
<div id="adminToast"
     class="toast-animate fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium max-w-sm
            {{ $toastType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}"
     role="alert">
    <span class="material-symbols-outlined icon-filled text-base flex-shrink-0">
        {{ $toastType === 'error' ? 'error' : 'check_circle' }}
    </span>
    {{ $toastMsg }}
</div>
@endif

        <!-- ── Stats Grid ───────────── -->
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-3">System Overview</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">

            <!-- Total Employees -->
            <div class="stat-card bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total Employees</p>
                    <div class="w-9 h-9 rounded-xl bg-primary/10 flex items-center justify-center">
                        <span class="material-symbols-outlined icon-filled text-primary text-[18px]">group</span>
                    </div>
                </div>
                <p class="text-3xl font-extrabold text-primary tracking-tight">{{ $totalEmployees }}</p>
                <p class="text-xs text-gray-400 mt-1">All active staff accounts</p>
            </div>

            <!-- CEO Pending Approvals (HR Admin Sole Approver) or Superadmin Governance Metric -->
            @if (! $isSuperAdmin)
            <div class="stat-card bg-white border {{ $totalCeoPending > 0 ? 'border-amber-200 bg-amber-50/20' : 'border-gray-200' }} rounded-xl p-5 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-xs font-semibold {{ $totalCeoPending > 0 ? 'text-amber-800' : 'text-gray-500' }} uppercase tracking-wide">CEO Approvals Pending</p>
                    <div class="w-9 h-9 rounded-xl {{ $totalCeoPending > 0 ? 'bg-amber-100' : 'bg-gray-100' }} flex items-center justify-center">
                        <span class="material-symbols-outlined icon-filled {{ $totalCeoPending > 0 ? 'text-amber-600' : 'text-gray-400' }} text-[18px]">verified_user</span>
                    </div>
                </div>
                <div class="flex items-baseline gap-2">
                    <p class="text-3xl font-extrabold {{ $totalCeoPending > 0 ? 'text-amber-600' : 'text-gray-700' }} tracking-tight">{{ $totalCeoPending }}</p>
                    @if ($totalCeoPending > 0)
                    <span class="text-xs font-bold text-amber-700 bg-amber-100 px-2 py-0.5 rounded-full animate-pulse">Action Required</span>
                    @endif
                </div>
                <p class="text-xs text-gray-400 mt-1">
                    {{ $leaveCount }} Leaves &bull;
                    {{ $claimCount }} Claims &bull;
                    {{ $tripCount }} Trips
                </p>
            </div>
            @else
            <div class="stat-card bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">System Governance</p>
                    <div class="w-9 h-9 rounded-xl bg-purple-50 flex items-center justify-center">
                        <span class="material-symbols-outlined icon-filled text-purple-600 text-[18px]">admin_panel_settings</span>
                    </div>
                </div>
                <p class="text-3xl font-extrabold text-purple-600 tracking-tight">Superadmin</p>
                <p class="text-xs text-gray-400 mt-1">User Lifecycle &amp; Audit Governance</p>
            </div>
            @endif

            <!-- Pending Activations -->
            <div class="stat-card bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Pending Activations</p>
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 flex items-center justify-center">
                        <span class="material-symbols-outlined icon-filled text-emerald-600 text-[18px]">how_to_reg</span>
                    </div>
                </div>
                <p class="text-3xl font-extrabold text-emerald-600 tracking-tight">{{ $pendingActivations }}</p>
                <p class="text-xs text-gray-400 mt-1">Registrations awaiting approval</p>
            </div>

        </div><!-- /stats-grid -->

        @if (! $isSuperAdmin)
        <!-- ── Executive Approvals Summary Card (HR Admin Sole Approver) ────────── -->
        <div id="ceo-approvals-summary" class="mb-6">
            <div class="bg-white border {{ $totalCeoPending > 0 ? 'border-amber-200 bg-gradient-to-r from-white via-white to-amber-50/40' : 'border-gray-200' }} rounded-xl p-5 shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-11 h-11 rounded-xl {{ $totalCeoPending > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center flex-shrink-0 shadow-sm">
                            <span class="material-symbols-outlined icon-filled text-[22px]">
                                {{ $totalCeoPending > 0 ? 'pending_actions' : 'verified_user' }}
                            </span>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-sm font-bold text-gray-900">Executive Approvals &mdash; CEO Queue</h2>
                                @if ($totalCeoPending > 0)
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                    {{ $totalCeoPending }} Pending
                                </span>
                                @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    <span class="material-symbols-outlined text-[13px]">check_circle</span>
                                    Up to date
                                </span>
                                @endif
                            </div>
                            <p class="text-xs text-gray-500 mt-1">
                                @if ($totalCeoPending > 0)
                                    There are currently <strong class="text-gray-900">{{ $totalCeoPending }}</strong> pending application(s) from the CEO:
                                    <span class="text-gray-700 font-medium">
                                        {{ $leaveCount }} Leave(s),
                                        {{ $claimCount }} Claim(s),
                                        {{ $tripCount }} Outstation Trip(s).
                                    </span>
                                @else
                                    All CEO leave requests, expense claims, and outstation trips have been reviewed and processed.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ route('admin.approvals.index') }}"
                           id="reviewExecutiveApprovalsBtn"
                           class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm {{ $totalCeoPending > 0 ? 'bg-primary text-white hover:bg-primary-hover ring-2 ring-primary/20' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 border border-gray-200' }}">
                            <span>Review Executive Approvals &rarr;</span>
                        </a>
                    </div>
                </div>
            </div>
        </div><!-- /ceo-approvals-summary -->
        @else
        <!-- ── Superadmin Governance Card ────────── -->
        <div id="superadmin-governance-summary" class="mb-6">
            <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center flex-shrink-0 shadow-sm">
                            <span class="material-symbols-outlined icon-filled text-[22px]">admin_panel_settings</span>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-sm font-bold text-gray-900">System Governance &amp; Record Audit</h2>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                    <span class="material-symbols-outlined text-[13px]">shield</span>
                                    Superadmin Exclusive
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1">
                                Manage user account lifecycle (Enable, Disable, Suspend) and perform administrative amendments on historical employee records.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ route('admin.approvals.index', ['category' => 'activity', 'status' => 'ALL']) }}"
                           class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm bg-purple-700 text-white hover:bg-purple-800">
                            <span>Audit &amp; Amendments &rarr;</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- ── Employee Table ─────────────────────────────────────────── -->
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-3">Employee Directory</p>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">

            <div class="flex items-center gap-3 px-5 py-3.5 border-b border-gray-100 flex-wrap">
                <h2 class="text-sm font-bold text-gray-900 flex-1 min-w-[140px]">All Staff Accounts</h2>

                <div class="relative">
                    <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[16px] pointer-events-none">search</span>
                    <input type="text"
                           id="empSearch"
                           placeholder="Search employees…"
                           aria-label="Search employees"
                           class="pl-8 pr-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-lg outline-none
                                  focus:border-primary focus:ring-2 focus:ring-primary/10 w-48 text-gray-700 placeholder-gray-400
                                  transition-all" />
                </div>
                <span class="text-xs text-gray-400 font-medium" id="empCountLabel">
                    {{ count($employees) }} records
                </span>

                @if (! $isSuperAdmin)
                <button type="button"
                        onclick="openUploadPayslipModal()"
                        id="btnOpenUploadPayslipModal"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold bg-primary text-white hover:bg-red-700 shadow-sm transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[16px]">upload_file</span>
                    Upload Payslip
                </button>

                <a href="{{ url('/UploadPayslips') }}"
                   id="btnBulkDistributionLink"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 hover:border-gray-300 shadow-sm transition-colors no-underline">
                    <span class="material-symbols-outlined text-[16px]">dynamic_feed</span>
                    Bulk Distribution
                </a>
                @endif
            </div>

            @if (count($employees) === 0)
            <div class="py-16 text-center">
                <span class="material-symbols-outlined text-gray-300 text-5xl block mb-3">group_off</span>
                <p class="text-sm text-gray-400">No employee records found.</p>
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full" id="empTable" aria-label="Employee directory table">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100">
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide w-10">#</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Employee</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Role</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Department</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Hire Date</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Status</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="empTableBody" class="divide-y divide-gray-50">
                        @foreach ($employees as $emp)
                        @php
                            $st = $emp->account_status !== null ? strtoupper($emp->account_status) : 'UNKNOWN';
                            $statusClasses = match ($emp->registration !== null ? 'PENDING' : $st) {
                                'ENABLED' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                                'DISABLED' => 'bg-red-50 text-primary border border-red-200',
                                'PENDING' => 'bg-amber-50 text-amber-700 border border-amber-200',
                                'SUSPENDED' => 'bg-violet-50 text-violet-700 border border-violet-200',
                                default => 'bg-gray-100 text-gray-500 border border-gray-200',
                            };
                        @endphp
                        <tr class="emp-row hover:bg-slate-50"
                            data-name="{{ mb_strtolower((string) $emp->full_name) }}"
                            data-email="{{ mb_strtolower((string) $emp->email) }}">

                            <td class="px-5 py-3.5 text-xs text-gray-300 font-medium">{{ $loop->iteration }}</td>

                            <td class="px-5 py-3.5">
                                <p class="text-sm font-semibold text-gray-900">{{ $emp->full_name ?? '—' }}</p>
                                <p class="text-xs text-gray-400 mt-0.5">{{ $emp->email ?? '' }}</p>
                            </td>

                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-primary border border-red-100">
                                    {{ $emp->role_name ?? '—' }}
                                </span>
                            </td>

                            <td class="px-5 py-3.5 text-sm text-gray-500">{{ $emp->dept_name ?? '—' }}</td>

                            <td class="px-5 py-3.5 text-xs text-gray-400">{{ $emp->hire_date ?? '—' }}</td>

                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold {{ $statusClasses }}">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current flex-shrink-0"></span>
                                    {{ $emp->registration !== null ? str_replace('_', ' ', $emp->registration) : $st }}
                                </span>
                            </td>

                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-1.5">
                                    @if ($isSuperAdmin)
                                        @if ($emp->registration !== null)
                                        @include('admin._approve-registration', ['returnUrl' => route('admin.dashboard')])
                                        @elseif ($st !== 'ENABLED')
                                        <form method="POST" action="{{ route('admin.users.status') }}" style="margin:0">
                                            @csrf
                                            <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                            <input type="hidden" name="status" value="ACTIVE" />
                                            <button type="submit"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold
                                                           bg-emerald-50 text-emerald-700 border border-emerald-200
                                                           hover:bg-emerald-100 transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined icon-filled text-[12px]">check_circle</span>
                                                Activate
                                            </button>
                                        </form>
                                        @endif
                                        @if ($st !== 'DISABLED')
                                        <form method="POST" action="{{ route('admin.users.status') }}" style="margin:0">
                                            @csrf
                                            <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                            <input type="hidden" name="status" value="INACTIVE" />
                                            <button type="submit"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold
                                                           bg-red-50 text-primary border border-red-200
                                                           hover:bg-red-100 transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined icon-filled text-[12px]">block</span>
                                                Deactivate
                                            </button>
                                        </form>
                                        @endif
                                        @if ($st !== 'DISABLED')
                                        <form method="POST" action="{{ route('admin.users.status') }}" style="margin:0">
                                            @csrf
                                            <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                            <input type="hidden" name="status" value="SUSPENDED" />
                                            <button type="submit"
                                                    onclick="return confirm('Suspend this account?');"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold
                                                           bg-amber-50 text-amber-700 border border-amber-200
                                                           hover:bg-amber-100 transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined icon-filled text-[12px]">pause_circle</span>
                                                Suspend
                                            </button>
                                        </form>
                                        @endif
                                    @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-medium text-gray-400 bg-gray-50 border border-gray-200" title="Account status modifications are restricted to Superadmin">
                                        <span class="material-symbols-outlined text-[13px]">lock</span>
                                        Read-Only
                                    </span>
                                    @endif
                                    @if (! $isSuperAdmin)
                                    <button type="button"
                                            onclick="openUploadPayslipModal({{ \Illuminate\Support\Js::from((string) $emp->id) }}, {{ \Illuminate\Support\Js::from((string) $emp->full_name) }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold
                                                   bg-slate-100 text-gray-700 border border-gray-200
                                                   hover:bg-red-50 hover:text-primary hover:border-red-200 transition-colors cursor-pointer"
                                            title="Upload payslip for {{ $emp->full_name ?? 'employee' }}">
                                        <span class="material-symbols-outlined text-[13px]">upload_file</span>
                                        Payslip
                                    </button>
                                    @endif
                                </div>
                            </td>

                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif

        </div><!-- /table card -->
@endsection

@push('scripts')
<script>

    // ── Live clock in topbar ───────────────────────────────────────────────
    function updateClock() {
        const el = document.getElementById('topbarTime');
        if (!el) return;
        el.textContent = new Date().toLocaleString('en-MY', {
            weekday: 'short', year: 'numeric', month: 'short',
            day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit'
        });
    }
    updateClock();
    setInterval(updateClock, 1000);

    // ── Toast auto-dismiss ─────────────────────────────────────────────────
    const toast = document.getElementById('adminToast');
    if (toast) {
        setTimeout(() => {
            toast.style.transition = 'opacity 0.35s, transform 0.35s';
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(20px)';
            setTimeout(() => toast.remove(), 350);
        }, 5000);
    }

    // ── Client-side employee search ────────────────────────────────────────
    const searchInput  = document.getElementById('empSearch');
    const tableBody    = document.getElementById('empTableBody');
    const countLabel   = document.getElementById('empCountLabel');
    const totalRecords = tableBody ? tableBody.querySelectorAll('tr').length : 0;

    if (searchInput && tableBody) {
        searchInput.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            let visible = 0;
            tableBody.querySelectorAll('tr').forEach(row => {
                const match = !q
                    || (row.dataset.name  || '').includes(q)
                    || (row.dataset.email || '').includes(q);
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (countLabel) {
                countLabel.textContent = visible + ' record' + (visible !== 1 ? 's' : '');
            }
        });
    }

    // Set initial count label
    if (countLabel && totalRecords > 0) {
        countLabel.textContent = totalRecords + ' record' + (totalRecords !== 1 ? 's' : '');
    }
</script>

@if (! $isSuperAdmin)
<!-- UPLOAD PAYSLIP MODAL (the endpoint /UploadPayslips is module 13) -->
<div id="uploadPayslipModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="uploadModalTitle">
    <div class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm transition-opacity" onclick="closeUploadPayslipModal()"></div>

    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden transform transition-all">

            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-primary/10 flex items-center justify-center text-primary">
                        <span class="material-symbols-outlined text-[20px]">upload_file</span>
                    </div>
                    <div>
                        <h3 id="uploadModalTitle" class="text-base font-bold text-gray-900">Upload Payroll Document</h3>
                        <p class="text-xs text-gray-500">Distribute payslip or EA form to staff</p>
                    </div>
                </div>
                <button type="button" onclick="closeUploadPayslipModal()" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-lg hover:bg-gray-100 transition-colors">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>

            <form id="singlePayslipForm" action="{{ url('/UploadPayslips') }}" method="POST" enctype="multipart/form-data" class="p-6 flex flex-col gap-4">
                @csrf
                <input type="hidden" name="redirect" value="dashboard" />

                <div class="flex flex-col gap-1.5">
                    <label for="modalTargetUser" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                        Recipient Employee <span class="text-primary">*</span>
                    </label>
                    <select id="modalTargetUser" name="targetUserId" required
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                        <option value="" disabled selected>Select employee…</option>
                        @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->full_name ?? 'ID #'.$emp->id }} ({{ $emp->dept_name ?? 'General' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="modalDocType" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                            Document Type <span class="text-primary">*</span>
                        </label>
                        <select id="modalDocType" name="document_type" required onchange="toggleModalMonth(this.value)"
                                class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                            <option value="PAYSLIP" selected>Payslip</option>
                            <option value="EAFORM">EA Form</option>
                        </select>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="modalPeriodYear" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                            Period Year <span class="text-primary">*</span>
                        </label>
                        <input id="modalPeriodYear" name="period_year" type="number" min="2000" max="2099" value="2026" required
                               class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all" />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5" id="modalMonthWrapper">
                    <label for="modalPeriodMonth" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                        Period Month <span class="text-primary">*</span>
                    </label>
                    <select id="modalPeriodMonth" name="period_month" required
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                        @foreach (['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as $month)
                        <option value="{{ $month }}" {{ $month === 'October' ? 'selected' : '' }}>{{ $month }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                        Document File (PDF) <span class="text-primary">*</span>
                    </label>
                    <div id="modalDropzone"
                         onclick="document.getElementById('modalPayslipFile').click()"
                         class="border-2 border-dashed border-gray-300 hover:border-primary/60 bg-gray-50/50 hover:bg-red-50/20 rounded-xl p-5 text-center cursor-pointer transition-all">
                        <span class="material-symbols-outlined text-[36px] text-gray-400 mb-1 block">upload_file</span>
                        <p id="modalFileNameLabel" class="text-xs font-semibold text-gray-700">Click to choose PDF or drag &amp; drop</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">PDF documents only &bull; max 25 MB</p>
                        <input type="file" id="modalPayslipFile" name="payslipFile" accept=".pdf" required class="hidden" onchange="handleModalFileSelect(this)" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100 mt-1">
                    <button type="button" onclick="closeUploadPayslipModal()"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl transition-colors cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" id="modalSubmitBtn"
                            class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl text-xs font-bold bg-primary text-white hover:bg-red-700 shadow-sm transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px]">cloud_upload</span>
                        <span>Upload Document</span>
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>
@endif

<script>
    function openUploadPayslipModal(empId, empName) {
        const modal = document.getElementById('uploadPayslipModal');
        if (!modal) return;
        if (empId) {
            const userSelect = document.getElementById('modalTargetUser');
            if (userSelect) userSelect.value = empId;
        }
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeUploadPayslipModal() {
        const modal = document.getElementById('uploadPayslipModal');
        if (!modal) return;
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    function toggleModalMonth(docType) {
        const wrapper = document.getElementById('modalMonthWrapper');
        const select = document.getElementById('modalPeriodMonth');
        if (!wrapper || !select) return;
        if (docType === 'EAFORM') {
            wrapper.classList.add('opacity-40', 'pointer-events-none');
            select.removeAttribute('required');
        } else {
            wrapper.classList.remove('opacity-40', 'pointer-events-none');
            select.setAttribute('required', 'required');
        }
    }

    function handleModalFileSelect(input) {
        const label = document.getElementById('modalFileNameLabel');
        if (!label) return;
        if (input.files && input.files.length > 0) {
            label.textContent = input.files[0].name;
            label.classList.add('text-primary');
        } else {
            label.textContent = 'Click to choose PDF or drag & drop';
            label.classList.remove('text-primary');
        }
    }

    const singlePayslipForm = document.getElementById('singlePayslipForm');
    if (singlePayslipForm) {
        singlePayslipForm.addEventListener('submit', function () {
            const btn = document.getElementById('modalSubmitBtn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                btn.innerHTML = '<span class="material-symbols-outlined text-[16px] animate-spin">progress_activity</span> Uploading...';
            }
        });
    }
</script>
@endpush
