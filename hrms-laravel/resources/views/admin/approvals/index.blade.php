{{-- Replaces: hrms-java/HRMS/web/admin/approvals.jsp (Executive Approvals / Audit & Amendments).
     Every form posts to the one "legacy" URL with the same "action" field as the Java page. --}}
@extends('layouts.admin')

@php
    $money = fn ($value) => \App\Services\ClaimService::money((string) $value) ?? '0.00';
    $js = fn ($value) => \Illuminate\Support\Js::from($value);
    $day = fn ($value) => $value instanceof \Carbon\Carbon ? $value->format('Y-m-d') : (string) $value;
    $hhmm = fn ($time) => $time !== null && $time !== '' ? substr((string) $time, 0, 5) : '';
    $postUrl = route('admin.approvals.legacy');
    $category = $currentCategory;
    $status = $currentStatus;
    $toastMsg = $adminError ?? $adminSuccess;
    $toastType = $adminError !== null ? 'error' : 'success';

    // Status badge shared by leaves, claims and activities.
    $badge = function (string $kind, ?string $raw) {
        $s = strtoupper((string) ($raw ?? 'PENDING'));
        $pending = match ($kind) {
            'leave' => in_array($s, ['PENDING', 'PENDING_VERIFICATION'], true),
            'claim' => in_array($s, ['PENDING', 'PENDING_SV', 'PENDING_VERIFICATION'], true),
            default => $s === 'PENDING',
        };
        // AWAITING_PAYOUT is an approved claim: it was shown as "Rejected" here (B103, fixed 28 Dec 2026)
        $approved = $kind === 'claim' ? in_array($s, ['APPROVED', 'AWAITING_PAYOUT', 'COMPLETED'], true) : $s === 'APPROVED';
        if ($s === 'INCOMPLETE') { // receipt or MC slip is overdue; a claim was shown as "Pending" (B107, fixed 28 Dec 2026)
            return ['<span class="material-symbols-outlined text-[13px]">warning</span>', 'Incomplete', 'bg-orange-50 text-orange-700 border border-orange-200'];
        }
        if ($pending) {
            return ['<span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>', 'Pending', 'bg-amber-50 text-amber-700 border border-amber-200'];
        }
        if ($approved) {
            return ['<span class="material-symbols-outlined text-[13px]">check_circle</span>', 'Approved', 'bg-emerald-50 text-emerald-700 border border-emerald-200'];
        }
        if ($s === 'EXPIRED') {
            return ['<span class="material-symbols-outlined text-[13px]">timer_off</span>', 'Expired', 'bg-slate-100 text-slate-600 border border-slate-300'];
        }
        if ($kind === 'claim' && $s === 'BLOCKED') { // new (22 Dec 2026): approved, then Finance blocked the payment
            return ['<span class="material-symbols-outlined text-[13px]">block</span>', 'Payment Blocked', 'bg-red-50 text-primary border border-red-200'];
        }
        // Every other status was shown as "Rejected" (B108, fixed 28 Dec 2026). Same words as the staff's own leave history.
        if ($s !== 'REJECTED') {
            [$icon, $text, $class] = match ($s) {
                'COMPLETED' => ['task_alt', 'Completed', 'bg-gray-100 text-gray-700 border border-gray-300'],
                'PENDING_CANCELLATION' => ['undo', 'Cancellation Requested', 'bg-orange-50 text-orange-700 border border-orange-200'],
                'CANCELLED' => ['event_busy', 'Cancelled', 'bg-slate-100 text-slate-600 border border-slate-300'], // new, 29 Dec 2026 (B6)
                'AUTO_CONVERTED' => ['sync_alt', 'Auto Converted', 'bg-purple-50 text-purple-700 border border-purple-200'],
                default => ['help', ucwords(strtolower(str_replace('_', ' ', $s))), 'bg-gray-100 text-gray-700 border border-gray-300'],
            };

            return ['<span class="material-symbols-outlined text-[13px]">'.$icon.'</span>', $text, $class];
        }

        return ['<span class="material-symbols-outlined text-[13px]">cancel</span>', 'Rejected', 'bg-red-50 text-primary border border-red-200'];
    };
    $simpleBadge = function (string $s) {
        return match ($s) {
            'APPROVED' => ['bg-emerald-100 text-emerald-800', 'bg-emerald-500', 'Approved'],
            'REJECTED' => ['bg-red-100 text-red-800', 'bg-red-500', 'Rejected'],
            default => ['bg-amber-100 text-amber-800', 'bg-amber-500', 'Pending'],
        };
    };
    // The HR Admin sees the CEO's requests, the Superadmin those of all staff (B106, fixed 28 Dec 2026: it said "CEO" for both).
    $ceo = $isSuperadmin ? '' : 'CEO ';
    $fallbackName = $isSuperadmin ? 'Employee' : 'CEO';
    $jobLine = fn ($row) => $isSuperadmin ? ($row->department_name ?? 'General') : 'Chief Executive Officer';
    $viewClass = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-white text-gray-700 hover:bg-gray-100 border border-gray-300 transition-colors cursor-pointer';
    $amendClass = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100 transition-colors cursor-pointer';
    $tabs = [
        ['attendance', 'ATTENDANCE', $pendingAttendanceCount, 'Pending Requests', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['claims', 'CLAIMS', $pendingClaimsCount, 'Pending Requests', 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z'],
        ['leaves', 'LEAVES', $pendingLeavesCount, 'Pending Requests', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
        // New (29 Dec 2026, B6): only the Superadmin decides leave cancellations.
        ...($isSuperadmin ? [['cancellations', 'LEAVE CANCELLATIONS', $pendingCancellationCount, 'Awaiting Decision', 'M6 18L18 6M8 7V3m8 4V3M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z']] : []),
        ['outstation', 'OUTSTATION', $pendingActivitiesCount, 'Pending Requests', 'M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0'],
        ['statutory', 'STATUTORY', $pendingStatutoryCount, 'Pending Requests', 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
        ['banking', 'BANKING', $pendingBankCount, 'Pending Requests', 'M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10zm4 4v4m4-4v4m4-4v4'],
        ['transfers', 'PENDING TRANSFER', $pendingTransfersCount, 'Due within 2 days', 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
    ];
    $filters = [['PENDING', 'Pending', 'bg-primary text-white shadow-sm'], ['APPROVED', 'Approved', 'bg-primary text-white shadow-sm'],
        ['REJECTED', 'Rejected', 'bg-primary text-white shadow-sm'], ['ALL', 'All Records', 'bg-primary text-white shadow-sm']];
    $conflicts = function (string $key) use ($conflictFlags) { return $conflictFlags[$key] ?? []; };
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/details-modal.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/action-slots.css') }}" />
@endpush

@section('content')
@if ($toastMsg !== null)
<div id="adminToast"
     class="toast-animate fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium max-w-sm {{ $toastType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}"
     role="alert">
    <span class="material-symbols-outlined icon-filled text-base flex-shrink-0">{{ $toastType === 'error' ? 'error' : 'check_circle' }}</span>
    {{ $toastMsg }}
</div>
@endif

<!-- Page Header & Overview Metrics -->
<div class="mb-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[24px]">{{ $isSuperadmin ? 'history_edu' : 'verified_user' }}</span>
                <h1 class="text-xl font-extrabold text-gray-900 tracking-tight">{!! $isSuperadmin ? 'Audit &amp; Amendments &mdash; Activity Records' : 'Executive Approvals &mdash; CEO Applications' !!}</h1>
            </div>
            <p class="text-xs text-gray-500 mt-1">
                {{ $isSuperadmin
                    ? 'Audit employee submissions and perform administrative amendments to correct dates, times, or descriptions on activity records.'
                    : 'Dedicated queue for review and adjudication of leave requests, expense claims, and outstation trips submitted by the Chief Executive Officer.' }}
            </p>
        </div>

        <!-- Status Summary Badge -->
        <div class="flex items-center gap-2">
            @if ($isSuperadmin)
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-red-50 text-primary border border-red-200 uppercase tracking-wider shadow-sm">
                <span class="material-symbols-outlined icon-filled text-[16px]">admin_panel_settings</span>
                Superadmin Audit Active
            </span>
            @elseif ($totalCeoPending > 0)
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 shadow-sm">
                <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                {{ $totalCeoPending }} Pending Review
            </span>
            @else
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shadow-sm">
                <span class="material-symbols-outlined text-[16px]">check_circle</span>
                All CEO Requests Cleared
            </span>
            @endif
        </div>
    </div>

    <!-- Status Filter Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
        <span class="text-xs font-bold uppercase tracking-wider text-gray-500">Adjudication Pipeline</span>
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0 m-flex-wrap">
            <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider mr-1">Status:</span>
            @foreach ($filters as [$code, $label, $activeClass])
                <a href="{{ route('admin.approvals.index', ['category' => $category, 'status' => $code]) }}" data-status-link="{{ $code }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all whitespace-nowrap {{ $status === $code ? $activeClass : 'bg-white border border-gray-200 text-gray-600 hover:border-red-300 hover:text-primary' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    <!-- Horizontal Scrollable Interactive Metric Cards Navigation Tabs -->
    <div class="flex overflow-x-auto gap-4 pb-4 mb-6 border-b border-gray-200 m-grid-2" role="tablist">
        @foreach ($tabs as [$key, $title, $count, $sub, $path])
        <button type="button" onclick="switchCategory('{{ $key }}')" id="tab-{{ $key }}"
                class="flex-shrink-0 w-48 p-4 text-left {{ $key === 'attendance' ? 'border-2 rounded-xl transition-all duration-200 border-primary bg-red-50 shadow-sm cursor-pointer' : 'border border-gray-200 rounded-xl bg-white hover:border-red-300 hover:shadow-md transition-all duration-200 group cursor-pointer' }}">
            <div class="flex justify-between items-center mb-2">
                <span class="text-sm font-semibold text-gray-500 group-hover:text-primary tab-title">{{ $title }}</span>
                <svg class="w-5 h-5 text-gray-400 group-hover:text-primary tab-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $path }}"></path></svg>
            </div>
            <div class="text-2xl font-extrabold text-gray-700 tab-count">{{ $count }}</div>
            <div class="text-xs text-gray-400 mt-1 tab-subtitle">{{ $sub }}</div>
        </button>
        @endforeach
    </div>

    <!-- ═══ SECTION: PENDING TRANSFER (cash advances not transferred yet) ═══ -->
    <div id="section-transfers" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">payments</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Pending Transfer — Approved Cash Advances ({{ $pendingTransfers->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($pendingTransfers->isEmpty())
                <div class="py-12 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-50 text-primary flex items-center justify-center mx-auto mb-3">
                        <span class="material-symbols-outlined text-2xl">account_balance_wallet</span>
                    </div>
                    <p class="text-sm font-bold text-gray-900">No cash advances requiring transfer</p>
                    <p class="text-xs text-gray-400 mt-1">Approved cash advances to be used within 2 days appear here until Finance has transferred them.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left m-cards">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase border-b border-gray-100">
                            <tr>
                                <th class="px-5 py-3.5">Staff Name</th>
                                <th class="px-4 py-3.5">Department</th>
                                <th class="px-4 py-3.5">Amount (RM)</th>
                                <th class="px-4 py-3.5">Proposed Date of Use</th>
                                <th class="px-4 py-3.5">Reason / Purpose</th>
                                <th class="px-5 py-3.5 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-xs">
                            @foreach ($pendingTransfers as $tr)
                            <tr class="hover:bg-red-50/30 transition-colors">
                                <td class="px-5 py-3.5 font-bold text-gray-900">{{ $tr->employee_name }}</td>
                                <td class="px-4 py-3.5 text-gray-600">{{ $tr->department_name }}</td>
                                <td class="px-4 py-3.5 font-bold text-emerald-700">RM {{ $tr->amount }}</td>
                                <td class="px-4 py-3.5 font-semibold text-gray-800">{{ $tr->proposed_date }}</td>
                                <td class="px-4 py-3.5 text-gray-600 max-w-xs truncate">{{ $tr->remarks }}</td>
                                <td class="px-5 py-3.5 text-right">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> Pending Transfer
                                    </span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- ═══ SECTION: ATTENDANCE AMENDMENTS ═══ -->
    <div id="section-attendance" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">schedule</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Attendance Amendment Requests ({{ $attendanceRequests->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($attendanceRequests->isEmpty())
                <div class="py-12 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-50 text-primary flex items-center justify-center mx-auto mb-3">
                        <span class="material-symbols-outlined text-2xl">event_available</span>
                    </div>
                    <p class="text-sm font-bold text-gray-900">No attendance amendment requests found</p>
                    <p class="text-xs text-gray-400 mt-1">There are no pending attendance correction or missed punch requests.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left m-cards">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase border-b border-gray-100">
                            <tr>
                                <th class="px-5 py-3.5">Employee Name</th>
                                <th class="px-4 py-3.5">Original Date</th>
                                <th class="px-4 py-3.5">Requested Clock In</th>
                                <th class="px-4 py-3.5">Requested Clock Out</th>
                                <th class="px-4 py-3.5">User Justification / Reason</th>
                                <th class="px-4 py-3.5">Status</th>
                                <th class="px-5 py-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-xs">
                            @foreach ($attendanceRequests as $att)
                            @php
                                $in12 = $att->clock_in_time?->format('h:i A');
                                $out12 = $att->proposed_clock_out?->format('h:i A') ?? null;
                                $clockOut12 = $att->clock_out_time?->format('h:i A');
                                $in24 = $att->clock_in_time?->format('H:i') ?? '—';
                                $proposed24 = $att->proposed_clock_out?->format('H:i') ?? '—';
                                $shiftStart = \App\Models\AttendanceLog::shiftStartOf($att->office_shift);
                                $shiftEnd = \App\Models\AttendanceLog::shiftEndOf($att->office_shift);
                                // B14 fix: a decision is stored as a closed request (no APPROVED / REJECTED value exists in the status column).
                                $processed = ! $att->correction_requested && $att->status !== 'MISSED_PUNCH' && $att->last_amended_at !== null;
                                $rejected = $processed && str_starts_with((string) $att->amendment_reason, \App\Services\AdminApprovalService::REJECTED_PREFIX);
                                $reason = ! empty($att->correction_reason) ? $att->correction_reason : (! empty($att->remarks) ? $att->remarks : 'Missed Punch Regularization');
                            @endphp
                            <tr class="hover:bg-red-50/30 transition-colors">
                                <td class="px-5 py-3.5">
                                    <div class="font-bold text-gray-900">{{ $att->employee_name }}</div>
                                    <div class="text-[11px] text-gray-400">{{ $att->department_name }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-medium text-gray-700">{{ $att->displayDate() }}</td>
                                <td class="px-4 py-3.5 font-medium text-gray-900">
                                    @if ($in12) {{ $in12 }} @else <span class="text-gray-400 italic">{{ \Carbon\Carbon::createFromFormat('H:i', $shiftStart)->format('h:i A') }} (Default)</span> @endif
                                </td>
                                <td class="px-4 py-3.5 font-bold text-gray-900">
                                    @if ($out12) {{ $out12 }}
                                    @elseif ($clockOut12) {{ $clockOut12 }}
                                    @else <span class="text-gray-400 italic">{{ \Carbon\Carbon::createFromFormat('H:i', $shiftEnd)->format('h:i A') }} (Proposed)</span> @endif
                                </td>
                                <td class="px-4 py-3.5 text-gray-600 max-w-xs truncate" title="{{ $att->correction_reason }}">{{ $reason }}</td>
                                <td class="px-4 py-3.5">
                                    @if ($processed && ! $rejected)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Approved</span>
                                    @elseif ($rejected)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-800"><span class="w-1.5 h-1.5 rounded-full bg-red-500"></span> Rejected</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold whitespace-nowrap bg-amber-100 text-amber-800"><span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> Pending Review</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    @if (! $processed && ! $isSuperadmin)
                                    <span class="text-xs text-gray-400 font-medium">Superadmin only</span>
                                    @elseif (! $processed)
                                    <div class="flex items-center justify-end gap-2">
                                        <form method="POST" action="{{ $postUrl }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="action" value="approveAttendance" />
                                            <input type="hidden" name="attendance_log_id" value="{{ $att->id }}" />
                                            <input type="hidden" name="logId" value="{{ $att->id }}" />
                                            <input type="hidden" name="requestedClockIn" value="{{ $in24 !== '—' ? $in24 : $shiftStart }}" />
                                            <input type="hidden" name="requestedClockOut" value="{{ $proposed24 !== '—' ? $proposed24 : $shiftEnd }}" />
                                            <input type="hidden" name="currentCategory" value="attendance" />
                                            <button type="submit" onclick="return confirm({{ $js('Approve attendance amendment for '.$att->employee_name.'?') }});"
                                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 transition-colors shadow-sm cursor-pointer">
                                                <span class="material-symbols-outlined text-[15px]">check_circle</span>
                                                Approve
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ $postUrl }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="action" value="rejectAttendance" />
                                            <input type="hidden" name="attendance_log_id" value="{{ $att->id }}" />
                                            <input type="hidden" name="logId" value="{{ $att->id }}" />
                                            <input type="hidden" name="currentCategory" value="attendance" />
                                            <button type="submit" onclick="return confirm({{ $js('Reject attendance amendment for '.$att->employee_name.'?') }});"
                                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-bold bg-red-50 text-red-700 border border-red-200 hover:bg-red-100 transition-colors shadow-sm cursor-pointer">
                                                <span class="material-symbols-outlined text-[15px]">cancel</span>
                                                Reject
                                            </button>
                                        </form>
                                    </div>
                                    @else
                                    <span class="text-xs text-gray-400 font-medium">Processed</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    @php
        // The approve / reject pair of one CEO application (HR Admin, pending only).
        $ceoForms = function (string $type, int $id, string $label, string $amountText = '') use ($postUrl, $category, $js) {
            $html = '';
            foreach ([['approveCeoRequest', 'Approve', 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100', 'check_circle', 'act-w-approve-hr'],
                ['rejectCeoRequest', 'Reject', 'bg-red-50 text-primary border border-red-200 hover:bg-red-100', 'cancel', 'act-w-reject-hr']] as [$action, $word, $classes, $icon, $slot]) {
                $text = $word.' CEO '.$label.' #'.$id.($word === 'Approve' ? $amountText : '').'?';
                $html .= '<span class="act-slot '.$slot.'"><form method="POST" action="'.e($postUrl).'" style="margin:0; display:inline">'
                    .csrf_field()
                    .'<input type="hidden" name="action" value="'.$action.'" /><input type="hidden" name="type" value="'.$type.'" />'
                    .'<input type="hidden" name="requestId" value="'.$id.'" /><input type="hidden" name="currentCategory" value="'.e($category).'" />'
                    .'<button type="submit" onclick="return confirm('.e((string) $js($text)).');" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold '.$classes.' transition-colors cursor-pointer">'
                    .'<span class="material-symbols-outlined icon-filled text-[13px]">'.$icon.'</span> '.$word.'</button></form></span>';
            }

            return new \Illuminate\Support\HtmlString($html);
        };
        $emptyCard = fn ($tint, $icon, $what, $desc) => new \Illuminate\Support\HtmlString(
            '<div class="py-12 text-center"><div class="w-12 h-12 rounded-full bg-'.$tint.'-50 text-'.$tint.'-600 flex items-center justify-center mx-auto mb-3">'
            .'<span class="material-symbols-outlined text-2xl">'.$icon.'</span></div>'
            .'<p class="text-sm font-bold text-gray-900">No '.e(strtolower($status)).' '.$what.'</p>'
            .'<p class="text-xs text-gray-400 mt-1">'.e($desc.' "'.$status.'".').'</p></div>'
        );
    @endphp

    <!-- ═══ SECTION: CLAIMS ═══ -->
    <div id="section-claims" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">receipt_long</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">{{ $ceo }}Expense Claims ({{ $ceoClaims->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($ceoClaims->isEmpty())
                {!! $emptyCard('red', 'receipt', 'claims found', 'There are no '.$ceo.'claims matching status') !!}
            @else
                <div class="overflow-x-auto">
                    {{-- Changed on request (28 Dec 2026): route, remarks and receipt are only in View Details, one line of facts per column --}}
                    <table class="w-full text-left whitespace-nowrap m-cards">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="adm-th !pr-3">Applicant</th>
                                <th class="adm-th !px-3">Claim Type</th>
                                <th class="adm-th !px-3">Claim Date</th>
                                <th class="adm-th !px-3 !text-right">Amount (RM)</th>
                                <th class="adm-th !px-3">Status</th>
                                <th class="adm-th !pl-3 w-px">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($ceoClaims as $cl)
                            @php
                                $clStatus = strtoupper($cl->status ?? 'PENDING');
                                $isPending = in_array($clStatus, ['PENDING', 'PENDING_SV', 'PENDING_VERIFICATION'], true);
                                [$bIcon, $bText, $bClass] = $badge('claim', $cl->status);
                                $clDate = $cl->purchase_date ?? $cl->proposed_date; // a cash advance may have a date of use only
                            @endphp
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="pl-5 pr-3 py-3 align-middle whitespace-normal min-w-[10rem]">
                                    <p class="text-sm font-semibold text-gray-900">{{ $cl->employee_name ?? $fallbackName }}</p>
                                    <p class="text-xs text-gray-500">{{ $jobLine($cl) }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle whitespace-normal min-w-[8rem]">
                                    <p class="text-sm font-medium text-gray-900">{{ $cl->typeLabel() }}</p>
                                    <p class="text-xs text-gray-500">#{{ $cl->id }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle text-sm text-gray-700">{{ $clDate ? $day($clDate) : '—' }}</td>
                                <td class="px-3 py-3 align-middle text-sm font-semibold text-gray-900 text-right tabular-nums">{{ $money($cl->amount) }}</td>
                                <td class="px-3 py-3 align-middle">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold {{ $bClass }}">{!! $bIcon !!} {{ $bText }}</span>
                                </td>
                                <td class="pl-3 pr-5 py-3 align-middle">
                                    {{-- Amend and Approve / Reject never apply to the same claim, so they share the place after View Details --}}
                                    <div class="flex items-center gap-1.5">
                                        <span class="act-slot act-w-view-hr">
                                            <button type="button" onclick="openModal('{{ $cl->id }}')"
                                                class="{{ $viewClass }}">
                                                <span class="material-symbols-outlined text-[14px]">visibility</span>
                                                View Details
                                            </button>
                                        </span>
                                        @if (($isSuperadmin || $isHrAdmin) && in_array($clStatus, ['APPROVED', 'COMPLETED'], true))
                                        <button type="button"
                                            class="{{ $amendClass }}"
                                            onclick="openAmendClaimModal({{ $js((string) $cl->id) }}, {{ $js((string) $cl->claim_type) }}, {{ $js($money($cl->amount)) }}, {{ $js($day($cl->purchase_date)) }}, {{ $js(str_replace(["\r", "\n"], ['', ' '], (string) $cl->remarks)) }})">
                                            <span class="material-symbols-outlined text-[13px]">edit_note</span>
                                            Amend
                                        </button>
                                        @elseif ($isHrAdmin && $isPending)
                                            {{ $ceoForms('claim', $cl->id, 'claim', ' for RM '.$money($cl->amount)) }}
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- ═══ SECTION: LEAVES ═══ -->
    <div id="section-leaves" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">event_note</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">{{ $ceo }}Leave Requests ({{ $ceoLeaves->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($ceoLeaves->isEmpty())
                {!! $emptyCard('red', 'event_busy', 'leave requests found', 'There are no '.$ceo.'leave applications matching status') !!}
            @else
                <div class="overflow-x-auto">
                    {{-- Changed on request (28 Dec 2026), like the claims list: remarks and MC slip are only in View Details --}}
                    <table class="w-full text-left whitespace-nowrap m-cards">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="adm-th !pr-3">Applicant</th>
                                <th class="adm-th !px-3">Leave Type</th>
                                <th class="adm-th !px-3">Dates</th>
                                <th class="adm-th !px-3 !text-right">Days</th>
                                <th class="adm-th !px-3">Status</th>
                                <th class="adm-th !pl-3 w-px">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($ceoLeaves as $lr)
                            @php
                                $lrStatus = strtoupper($lr->status ?? 'PENDING');
                                $isPending = in_array($lrStatus, ['PENDING', 'PENDING_VERIFICATION'], true);
                                [$bIcon, $bText, $bClass] = $badge('leave', $lr->status);
                            @endphp
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="pl-5 pr-3 py-3 align-middle whitespace-normal min-w-[10rem]">
                                    <p class="text-sm font-semibold text-gray-900">{{ $lr->employee_name ?? $fallbackName }}</p>
                                    <p class="text-xs text-gray-500">{{ $jobLine($lr) }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle whitespace-normal min-w-[8rem]">
                                    <p class="text-sm font-medium text-gray-900">{{ $lr->typeLabel() }}</p>
                                    <p class="text-xs text-gray-500">#{{ $lr->id }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle text-sm text-gray-700">{{ $day($lr->start_date) }} &rarr; {{ $day($lr->end_date) }}</td>
                                <td class="px-3 py-3 align-middle text-sm font-semibold text-gray-900 text-right tabular-nums">{{ (int) $lr->total_days }}</td>
                                <td class="px-3 py-3 align-middle">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold {{ $bClass }}">{!! $bIcon !!} {{ $bText }}</span>
                                </td>
                                <td class="pl-3 pr-5 py-3 align-middle">
                                    <div class="flex items-center gap-1.5">
                                        <span class="act-slot act-w-view-hr">
                                            <button type="button" class="{{ $viewClass }}"
                                                data-emp="{{ $lr->employee_name ?? $fallbackName }}"
                                                data-job="{{ $jobLine($lr) }}"
                                                data-dates="{{ $day($lr->start_date) }} to {{ $day($lr->end_date) }}"
                                                data-amount="{{ (int) $lr->total_days }} Days"
                                                data-remarks="{{ $lr->remarks ?? '' }}"
                                                data-file="{{ $lr->mc_slip_url ?? '' }}"
                                                data-conflicts="{{ implode('|||', $conflicts('leave_'.$lr->id)) }}"
                                                data-amended-at="{{ $lr->last_amended_at ? substr((string) $lr->last_amended_at->format('Y-m-d H:i:s'), 0, 16) : '' }}"
                                                data-amended-reason="{{ $lr->amendment_reason ?? '' }}"
                                                onclick="openDetailsModal(this)">
                                                <span class="material-symbols-outlined text-[14px]">visibility</span>
                                                View Details
                                            </button>
                                        </span>
                                        @if (($isSuperadmin || $isHrAdmin) && $lrStatus === 'APPROVED')
                                        <button type="button" class="{{ $amendClass }}"
                                            onclick="openAmendLeaveModal({{ $js((string) $lr->id) }}, {{ $js((string) $lr->leave_type) }}, {{ $js($day($lr->start_date)) }}, {{ $js($day($lr->end_date)) }}, {{ $js((string) (int) $lr->total_days) }}, {{ $js(str_replace(["\r", "\n"], ['', ' '], (string) $lr->remarks)) }})">
                                            <span class="material-symbols-outlined text-[13px]">edit_note</span>
                                            Amend
                                        </button>
                                        @elseif ($isHrAdmin && $isPending)
                                            {{ $ceoForms('leave', $lr->id, 'leave request') }}
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- ═══ SECTION: LEAVE CANCELLATION REQUESTS (new, 29 Dec 2026, B6; Superadmin only) ═══ -->
    @if ($isSuperadmin)
    <div id="section-cancellations" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">event_busy</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Leave Cancellation Requests ({{ $cancellationRequests->count() }})</h2>
            </div>
        </div>
        <p class="text-xs text-gray-500 mb-3">Staff asked to cancel these approved leaves. Approve to cancel the leave and give its days back; Reject to keep it approved. A leave that ends before a decision counts as taken and becomes Completed. The status filter above does not apply to this list.</p>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($cancellationRequests->isEmpty())
                <div class="py-12 text-center">
                    <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3"><span class="material-symbols-outlined text-2xl">event_available</span></div>
                    <p class="text-sm font-bold text-gray-900">No cancellation requests waiting</p>
                    <p class="text-xs text-gray-400 mt-1">Requests appear here when staff ask to cancel an approved leave.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left whitespace-nowrap m-cards">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="adm-th !pr-3">Applicant</th>
                                <th class="adm-th !px-3">Leave Type</th>
                                <th class="adm-th !px-3">Dates</th>
                                <th class="adm-th !px-3 !text-right">Days</th>
                                <th class="adm-th !pl-3 w-px">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($cancellationRequests as $lr)
                            @php $who = $lr->employee_name ?? 'Employee'; @endphp
                            <tr class="hover:bg-gray-50 transition-colors" data-cancellation="{{ $lr->id }}">
                                <td class="pl-5 pr-3 py-3 align-middle whitespace-normal min-w-[10rem]">
                                    <p class="text-sm font-semibold text-gray-900">{{ $who }}</p>
                                    <p class="text-xs text-gray-500">{{ $lr->department_name ?? 'General' }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle whitespace-normal min-w-[8rem]">
                                    <p class="text-sm font-medium text-gray-900">{{ $lr->typeLabel() }}</p>
                                    <p class="text-xs text-gray-500">#{{ $lr->id }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle text-sm text-gray-700">{{ $day($lr->start_date) }} &rarr; {{ $day($lr->end_date) }}</td>
                                <td class="px-3 py-3 align-middle text-sm font-semibold text-gray-900 text-right tabular-nums">{{ (int) $lr->total_days }}</td>
                                <td class="pl-3 pr-5 py-3 align-middle">
                                    <div class="flex items-center gap-1.5">
                                        <span class="act-slot act-w-view-hr">
                                            <button type="button" class="{{ $viewClass }}"
                                                data-emp="{{ $who }}"
                                                data-job="{{ $lr->department_name ?? 'General' }}"
                                                data-dates="{{ $day($lr->start_date) }} to {{ $day($lr->end_date) }}"
                                                data-amount="{{ (int) $lr->total_days }} Days"
                                                data-remarks="{{ $lr->remarks ?? '' }}"
                                                data-file="{{ $lr->mc_slip_url ?? '' }}"
                                                onclick="openDetailsModal(this)">
                                                <span class="material-symbols-outlined text-[14px]">visibility</span>
                                                View Details
                                            </button>
                                        </span>
                                        @foreach ([['approveCancellation', 'Approve', 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100', 'check_circle', 'Approve the cancellation of leave #'.$lr->id.' for '.$who.'? The leave becomes Cancelled and its days go back to the balance.'], ['rejectCancellation', 'Reject', 'bg-red-50 text-primary border border-red-200 hover:bg-red-100', 'cancel', 'Reject the cancellation request for leave #'.$lr->id.'? The leave stays approved.']] as [$act, $word, $cls, $ico, $ask])
                                        <form method="POST" action="{{ $postUrl }}" style="margin:0; display:inline">
                                            @csrf
                                            <input type="hidden" name="action" value="{{ $act }}" />
                                            <input type="hidden" name="requestId" value="{{ $lr->id }}" />
                                            <input type="hidden" name="currentCategory" value="cancellations" />
                                            <button type="submit" onclick="return confirm({{ $js($ask) }});"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold {{ $cls }} transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined icon-filled text-[13px]">{{ $ico }}</span>
                                                {{ $word }}
                                            </button>
                                        </form>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
    @endif

    <!-- ═══ SECTION: OUTSTATION TRIPS / ACTIVITIES ═══ -->
    <div id="section-outstation" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">commute</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">{{ $ceo }}Outstation Trips ({{ $ceoActivities->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($ceoActivities->isEmpty())
                {!! $emptyCard('red', 'travel_explore', 'outstation trips found', 'There are no '.$ceo.'activity reports matching status') !!}
            @else
                <div class="overflow-x-auto">
                    {{-- Changed on request (28 Dec 2026), like the claims list: client, time and details are only in View Details --}}
                    <table class="w-full text-left whitespace-nowrap m-cards">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="adm-th !pr-3">Applicant</th>
                                <th class="adm-th !px-3">Category</th>
                                <th class="adm-th !px-3">Date</th>
                                <th class="adm-th !px-3">Location</th>
                                <th class="adm-th !px-3">Status</th>
                                <th class="adm-th !pl-3 w-px">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($ceoActivities as $ar)
                            @php
                                $arStatus = strtoupper($ar->status ?? 'PENDING');
                                $isPending = $arStatus === 'PENDING';
                                [$bIcon, $bText, $bClass] = $badge('activity', $ar->status);
                                $arDate = $day($ar->activity_date);
                            @endphp
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="pl-5 pr-3 py-3 align-middle whitespace-normal min-w-[10rem]">
                                    <p class="text-sm font-semibold text-gray-900">{{ $ar->employee_name ?? $fallbackName }}</p>
                                    <p class="text-xs text-gray-500">{{ $jobLine($ar) }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle whitespace-normal min-w-[8rem]">
                                    <p class="text-sm font-medium text-gray-900">{{ $ar->categoryLabel() }}</p>
                                    <p class="text-xs text-gray-500">#{{ $ar->id }}</p>
                                </td>
                                <td class="px-3 py-3 align-middle text-sm text-gray-700">{{ $arDate }}</td>
                                <td class="px-3 py-3 align-middle text-sm text-gray-700 whitespace-normal min-w-[8rem] max-w-[16rem] break-words">{{ $ar->location ?: '—' }}</td>
                                <td class="px-3 py-3 align-middle">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold {{ $bClass }}">{!! $bIcon !!} {{ $bText }}</span>
                                </td>
                                <td class="pl-3 pr-5 py-3 align-middle">
                                    <div class="flex items-center gap-1.5">
                                        <span class="act-slot act-w-view-hr">
                                            <button type="button" class="{{ $viewClass }}"
                                                data-type="activity"
                                                data-emp="{{ $ar->employee_name ?? $fallbackName }}"
                                                data-job="{{ $jobLine($ar) }}"
                                                data-date="{{ $arDate }}"
                                                data-dates="{{ $arDate }}"
                                                data-start-time="{{ $ar->start_time ?? '' }}"
                                                data-end-time="{{ $ar->end_time ?? '' }}"
                                                data-time="{{ $ar->formattedTime() }}"
                                                data-category="{{ $ar->categoryLabel() }}"
                                                data-title="{{ $ar->activity_name ?? '' }}"
                                                data-location="{{ $ar->location ?? '' }}"
                                                data-client="{{ $ar->client_name ?? '' }}"
                                                data-amount="{{ $ar->formattedTime() }}"
                                                data-remarks="{{ $ar->client_name !== null ? $ar->client_name.' - '.$ar->activity_details : ($ar->activity_details ?? '') }}"
                                                data-file="{{ $ar->document_url ?? '' }}"
                                                data-conflicts="{{ implode('|||', $conflicts('activity_'.$ar->id)) }}"
                                                onclick="openDetailsModal(this)">
                                                <span class="material-symbols-outlined text-[14px]">visibility</span>
                                                View Details
                                            </button>
                                        </span>
                                        @if ($isSuperadmin)
                                        <button type="button" class="{{ $amendClass }}"
                                            onclick="openAmendActivityModal({{ $js((string) $ar->id) }}, {{ $js((string) $ar->activity_name) }}, {{ $js($arDate) }}, {{ $js($hhmm($ar->start_time)) }}, {{ $js($hhmm($ar->end_time)) }}, {{ $js((string) $ar->location) }}, {{ $js((string) $ar->client_name) }}, {{ $js(str_replace("\n", ' ', (string) $ar->activity_details)) }})">
                                            <span class="material-symbols-outlined text-[13px]">edit_note</span>
                                            Amend
                                        </button>
                                        @elseif ($isHrAdmin && $isPending)
                                            {{ $ceoForms('activity', $ar->id, 'outstation trip') }}
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- ═══ SECTION: STATUTORY CHANGE REQUESTS ═══ -->
    <div id="section-statutory" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">badge</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Statutory Change Requests ({{ $statutoryRequests->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($statutoryRequests->isEmpty())
                {!! $emptyCard('red', 'verified_user', 'statutory change requests', 'There are no employee statutory change requests matching status') !!}
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left m-cards">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-400 uppercase border-b border-gray-100">
                            <tr>
                                <th class="px-4 py-3">Employee</th>
                                <th class="px-4 py-3">Requested Numbers (EPF / SOCSO / Tax)</th>
                                <th class="px-4 py-3">Justification</th>
                                <th class="px-4 py-3">Requested Date</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @foreach ($statutoryRequests as $scr)
                            @php
                                $scrStatus = strtoupper($scr->status ?? 'PENDING');
                                [$sClass, $sDot, $sText] = $simpleBadge($scrStatus);
                                $name = $scr->full_name ?? 'Employee';
                            @endphp
                            <tr class="hover:bg-slate-50 transition-colors">
                                <td class="px-4 py-3.5">
                                    <p class="font-bold text-gray-900 text-xs">{{ $scr->full_name ?? 'Employee #'.$scr->user_id }}</p>
                                    <span class="text-[10px] text-gray-400 block">{{ $scr->department_name ?? 'General' }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-xs">
                                    <div class="font-mono space-y-0.5">
                                        <div><span class="text-gray-400">EPF:</span> <span class="font-semibold text-gray-900">{{ trim((string) $scr->kwsp_number) !== '' ? $scr->kwsp_number : '—' }}</span></div>
                                        <div><span class="text-gray-400">SOCSO:</span> <span class="font-semibold text-gray-900">{{ trim((string) $scr->socso_number) !== '' ? $scr->socso_number : '—' }}</span></div>
                                        <div><span class="text-gray-400">Tax:</span> <span class="font-semibold text-gray-900">{{ trim((string) $scr->tax_number) !== '' ? $scr->tax_number : '—' }}</span></div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-xs text-gray-700 max-w-xs">
                                    <p class="truncate" title="{{ $scr->justification ?? '' }}">{{ $scr->justification ?? '—' }}</p>
                                </td>
                                <td class="px-4 py-3.5 text-xs text-gray-500 whitespace-nowrap">{{ $scr->created_at ? $scr->created_at->format('Y-m-d') : '—' }}</td>
                                <td class="px-4 py-3.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $sClass }}"><span class="w-1.5 h-1.5 rounded-full {{ $sDot }}"></span> {{ $sText }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if ($scrStatus === 'PENDING')
                                            @foreach ([['approveStatutory', 'Approve', 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100', 'check_circle', 'Approve statutory update for '.$name.'? This will update their master profile records.'], ['rejectStatutory', 'Reject', 'bg-red-50 text-primary border border-red-200 hover:bg-red-100', 'cancel', 'Reject statutory update for '.$name.'?']] as [$act, $word, $cls, $ico, $ask])
                                            <form method="POST" action="{{ $postUrl }}" style="margin:0; display:inline">
                                                @csrf
                                                <input type="hidden" name="action" value="{{ $act }}" />
                                                <input type="hidden" name="requestId" value="{{ $scr->id }}" />
                                                <input type="hidden" name="currentCategory" value="{{ $category }}" />
                                                <button type="submit" onclick="return confirm({{ $js($ask) }});"
                                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold {{ $cls }} transition-colors cursor-pointer">
                                                    <span class="material-symbols-outlined icon-filled text-[13px]">{{ $ico }}</span>
                                                    {{ $word }}
                                                </button>
                                            </form>
                                            @endforeach
                                        @else
                                            <span class="text-xs text-gray-400">Processed</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- ═══ SECTION: BANKING DETAILS AMENDMENT REQUESTS ═══ -->
    <div id="section-banking" class="category-section hidden mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[20px]">account_balance</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Banking Details Amendment Requests ({{ $bankRequests->count() }})</h2>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if ($bankRequests->isEmpty())
                {!! $emptyCard('red', 'account_balance', 'bank detail amendment requests', 'There are no employee bank detail amendment requests matching status') !!}
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left m-cards">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-400 uppercase border-b border-gray-100">
                            <tr>
                                <th class="px-4 py-3">Employee</th>
                                <th class="px-4 py-3">Requested Bank Details</th>
                                <th class="px-4 py-3">Account Holder Name</th>
                                <th class="px-4 py-3">Requested Date</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @foreach ($bankRequests as $bcr)
                            @php
                                $bcrStatus = strtoupper($bcr->status ?? 'PENDING');
                                [$sClass, $sDot, $sText] = $simpleBadge($bcrStatus);
                                $name = $bcr->full_name ?? 'Employee';
                            @endphp
                            <tr class="hover:bg-slate-50 transition-colors">
                                <td class="px-4 py-3.5">
                                    <p class="font-bold text-gray-900 text-xs">{{ $bcr->full_name ?? 'Employee #'.$bcr->user_id }}</p>
                                    <span class="text-[10px] text-gray-400 block">{{ $bcr->department_name ?? 'General' }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-xs">
                                    <div class="space-y-0.5">
                                        <div class="font-bold text-gray-900 flex items-center gap-1">
                                            <span class="material-symbols-outlined text-[14px] text-gray-400">account_balance</span>
                                            {{ $bcr->bank_name ?? '—' }}
                                        </div>
                                        <div class="font-mono text-gray-600">Acct: <span class="font-semibold text-gray-900">{{ $bcr->account_number ?? '—' }}</span></div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-xs font-semibold text-gray-800">{{ $bcr->bank_account_holder_name ?? '—' }}</td>
                                <td class="px-4 py-3.5 text-xs text-gray-500 whitespace-nowrap">{{ $bcr->created_at ? $bcr->created_at->format('Y-m-d') : '—' }}</td>
                                <td class="px-4 py-3.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $sClass }}"><span class="w-1.5 h-1.5 rounded-full {{ $sDot }}"></span> {{ $sText }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if ($bcrStatus === 'PENDING')
                                            @foreach ([['approveBank', 'Approve', 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100', 'check_circle', 'Approve bank details amendment for '.$name.'? This will update their active banking profile.'], ['rejectBank', 'Reject', 'bg-red-50 text-primary border border-red-200 hover:bg-red-100', 'cancel', 'Reject bank details amendment for '.$name.'?']] as [$act, $word, $cls, $ico, $ask])
                                            <form method="POST" action="{{ $postUrl }}" style="margin:0; display:inline">
                                                @csrf
                                                <input type="hidden" name="action" value="{{ $act }}" />
                                                <input type="hidden" name="requestId" value="{{ $bcr->id }}" />
                                                <input type="hidden" name="currentCategory" value="{{ $category }}" />
                                                <button type="submit" onclick="return confirm({{ $js($ask) }});"
                                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold {{ $cls }} transition-colors cursor-pointer">
                                                    <span class="material-symbols-outlined icon-filled text-[13px]">{{ $ico }}</span>
                                                    {{ $word }}
                                                </button>
                                            </form>
                                            @endforeach
                                        @else
                                            <span class="text-xs text-gray-400">Processed</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- ═══ CLAIM DETAILS CONTENT (shown in the shared View Details modal; shell lives in assets/js/details-modal.js) ═══ -->
@foreach ($ceoClaims as $req)
@php $purchase = $req->purchase_date ? $day($req->purchase_date) : null; @endphp
<div id="claim-body-{{ $req->id }}" class="hidden" data-status="{{ $req->status }}" data-title="{{ $req->typeLabel() }} Details (#{{ $req->id }})">
    @if ($req->status === 'BLOCKED')
    <div class="bg-red-50 text-red-800 border-l-4 border-red-500 p-3 text-xs rounded">
        <p class="font-bold flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px]">block</span>Payment blocked by Finance{{ $req->blocked_at ? ' on '.$req->blocked_at->format('Y-m-d H:i') : '' }}</p>
        <p class="mt-1 whitespace-pre-line break-words"><span class="font-semibold">Reason:</span> {{ $req->block_reason ?: 'Not given' }}</p>
    </div>
    @endif
    @if ($req->last_amended_at)
    <div class="bg-amber-50 text-amber-800 border-l-4 border-amber-400 p-2 text-xs rounded">
        Amended by Admin on <span class="font-semibold">{{ substr($req->last_amended_at->format('Y-m-d H:i:s'), 0, 16) }}</span> &mdash; Reason: <span class="font-semibold">{{ ! empty($req->amendment_reason) ? $req->amendment_reason : 'N/A' }}</span>
    </div>
    @endif
    <div>
        <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Employee Name</p>
        <p class="font-body-lg text-body-lg text-on-surface font-semibold">{{ $req->employee_name }}</p>
        <p class="text-xs text-secondary">{{ $jobLine($req) }}{{ $isSuperadmin ? '' : ' • Glosev Management' }}</p>
        @foreach ($conflicts('claim_'.$req->id) as $cf)
            <div class="mt-2 bg-amber-50 text-amber-800 border border-amber-300 text-xs px-2.5 py-1 rounded-md flex items-center gap-1.5">
                <span class="material-symbols-outlined text-amber-600 text-[15px] shrink-0" style="font-variation-settings:'FILL' 1;">warning</span>
                <span>{{ $cf }}</span>
            </div>
        @endforeach
    </div>
    <div class="grid grid-cols-2 gap-md">
        <div>
            <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Purchase / Claim Date</p>
            <p class="font-body-md text-body-md text-on-surface">{{ $purchase ?? 'N/A' }}</p>
        </div>
        <div>
            <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Total Amount</p>
            <p class="font-body-md text-body-md text-on-surface font-semibold text-primary">RM {{ $money($req->amount) }}</p>
        </div>
    </div>
    @include('claim._advance', ['claim' => $req])
    <div>
        <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Remarks / Reason</p>
        <p class="font-body-md text-body-md text-on-surface bg-surface-container-lowest p-sm rounded-lg border border-outline-variant break-words">{{ ! empty($req->remarks) ? $req->remarks : 'No remarks provided.' }}</p>
    </div>

    @if ($req->claim_type === 'PURCHASE')
        <div class="flex flex-col gap-xs mt-xs">
            <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-1">Claim Items</p>
            <div class="space-y-2">
                @forelse ($req->items as $item)
                    <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200 text-sm">
                        <div class="flex justify-between items-start gap-2">
                            <div class="min-w-0 break-words">
                                <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Item {{ $loop->index + 1 }} &middot; {{ $item->item_category }}</span>
                                <span class="text-gray-700 font-medium block break-words">{{ ! empty($item->item_description) ? $item->item_description : '—' }}</span>
                            </div>
                            <span class="font-bold text-gray-900 shrink-0">RM {{ $money($item->item_amount) }}</span>
                        </div>
                        <div class="mt-2 pt-2 border-t border-gray-200 text-xs text-gray-500"><span>Date: {{ $purchase ?? 'N/A' }}</span></div>
                    </div>
                @empty
                    <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200 flex justify-between items-center text-sm">
                        <span class="text-gray-500 italic">No line items recorded for this claim</span>
                    </div>
                @endforelse
                <div class="bg-primary/5 p-3 rounded-lg border border-primary/20 flex justify-between items-center mt-3">
                    <span class="text-sm font-bold text-on-surface">Grand Total (All Items)</span>
                    <span class="text-base font-bold text-primary">RM {{ $req->items->isNotEmpty() ? $req->itemsTotal() : $money($req->amount) }}</span>
                </div>
            </div>
            <div class="mt-3">
                @if (! empty($req->receipt_url))
                    <a href="{{ url('/uploads/'.$req->receipt_url) }}" target="_blank" class="gdm-btn appearance-none inline-flex items-center gap-xs no-underline">
                        <span class="material-symbols-outlined text-[18px]">receipt_long</span>
                        View Receipt
                    </a>
                @else
                    <span class="text-xs text-gray-500 italic">No receipt attached</span>
                @endif
            </div>
        </div>
    @endif

    @if ($req->claim_type === 'MILEAGE' || ! empty($req->origin) || ! empty($req->destination))
        <div class="flex flex-col gap-xs mt-xs">
            <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-1">Mileage Verification</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50 p-3 rounded-lg border border-gray-200">
                <div class="break-words">
                    <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Origin (Point A)</span>
                    <span class="origin-text-class text-sm font-semibold text-gray-900 block break-words">{{ $req->origin }}</span>
                </div>
                <div class="break-words">
                    <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Destination (Point {{ chr(66 + max(0, count($req->tripLegs()) - 1)) }})</span>
                    <span class="dest-text-class text-sm font-semibold text-gray-900 block break-words">{{ $req->destination }}</span>
                </div>
                <div class="col-span-1 md:col-span-2 pt-2 border-t border-gray-200 flex justify-between items-center">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Calculated Distance</span>
                    <div class="flex items-center gap-2">
                        @if ($req->isRoundTrip())
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-red-50 text-primary border border-red-200 uppercase">Round Trip</span>
                        @endif
                        <span class="text-base font-bold text-red-600">{{ $req->total_distance }} KM</span>
                    </div>
                </div>
            </div>
            @include('claim._legs', ['claim' => $req])
            <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mt-3 mb-1">Route Map Preview</p>
            <div data-trip="{{ $req->isRoundTrip() ? '' : $req->trip_breakdown }}" class="modal-route-map w-full h-48 rounded-xl border border-gray-200 bg-gray-50 flex items-center justify-center">
                <span class="text-xs text-secondary">Loading route preview...</span>
            </div>
            <div class="modal-toll-container mt-4 border-t border-gray-200 pt-4">
                <h4 class="text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide">Toll Expenses</h4>
                <div class="space-y-2">
                    @forelse ($req->tolls as $toll)
                        <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200 flex justify-between items-center text-sm">
                            <span class="text-gray-700 font-medium">{{ $toll->toll_name }}</span>
                            <span class="font-bold text-gray-900">RM {{ $money($toll->amount) }}</span>
                        </div>
                    @empty
                        <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200 flex justify-between items-center text-sm">
                            <span class="text-gray-500 italic">No individual tolls submitted</span>
                            <span class="font-semibold text-gray-500">RM 0.00</span>
                        </div>
                    @endforelse
                    <div class="bg-primary/5 p-3 rounded-lg border border-primary/20 flex justify-between items-center mt-3">
                        <span class="text-sm font-bold text-on-surface">Grand Total (Distance + Tolls)</span>
                        <span class="text-base font-bold text-primary">RM {{ $money($req->amount) }}</span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if (! empty($req->receipt_url) && $req->claim_type !== 'PURCHASE')
        <div class="mt-xs">
            <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Attachment / Receipt</p>
            <a href="{{ url('/uploads/'.$req->receipt_url) }}" target="_blank" class="inline-flex items-center gap-xs text-primary font-medium hover:underline text-body-md">
                <span class="material-symbols-outlined text-[18px]">open_in_new</span>
                View Document
            </a>
        </div>
    @endif
</div>
@endforeach

@if ($isSuperadmin)
<!-- Amend Activity Modal -->
<div id="amendActivityModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between bg-surface-container-lowest">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-full bg-amber-50 flex items-center justify-center text-amber-600"><span class="material-symbols-outlined text-[18px]">edit_note</span></div>
                <div>
                    <h3 class="font-bold text-gray-900 text-sm">Amend Activity Report</h3>
                    <p class="text-xs text-gray-500">Modify details for <span id="amend-modal-id-text" class="font-mono"></span></p>
                </div>
            </div>
            <button onclick="closeAmendActivityModal()" class="text-gray-400 hover:text-gray-600 transition-colors"><span class="material-symbols-outlined">close</span></button>
        </div>
        <div class="p-5 overflow-y-auto max-h-[70vh]">
            <form id="amendActivityForm" method="POST" action="{{ $postUrl }}" class="space-y-4">
                @csrf
                <input type="hidden" name="action" value="amendActivity" />
                <input type="hidden" name="activityId" id="amend-activityId" value="" />
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Activity Title</label>
                    <input type="text" name="activityName" id="amend-activityName" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Date</label>
                        <input type="date" name="activityDate" id="amend-activityDate" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Location</label>
                        <input type="text" name="location" id="amend-location" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Start Time</label>
                        <input type="time" name="startTime" id="amend-startTime" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">End Time</label>
                        <input type="time" name="endTime" id="amend-endTime" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Client Name</label>
                    <input type="text" name="clientName" id="amend-clientName" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Details</label>
                    <textarea name="activityDetails" id="amend-activityDetails" rows="3" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2"></textarea>
                </div>
            </form>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 bg-gray-50">
            <button type="button" onclick="closeAmendActivityModal()" class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 transition-colors">Cancel</button>
            <button type="button" onclick="document.getElementById('amendActivityForm').submit();" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold shadow-sm transition-colors flex items-center gap-1">
                <span class="material-symbols-outlined text-[14px]">save</span> Save Changes
            </button>
        </div>
    </div>
</div>
@endif

@if ($isSuperadmin || $isHrAdmin)
<!-- AMEND LEAVE MODAL (FOR APPROVED LEAVE RECORDS) -->
<div id="amendLeaveModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between bg-surface-container-lowest">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-full bg-amber-50 flex items-center justify-center text-amber-600"><span class="material-symbols-outlined text-[18px]">edit_calendar</span></div>
                <div>
                    <h3 class="font-bold text-gray-900 text-sm">Amend Approved Leave Application</h3>
                    <p class="text-xs text-gray-500">Record <span id="amend-leave-id-text" class="font-mono"></span> &bull; Leave balance reconciles automatically</p>
                </div>
            </div>
            <button type="button" onclick="closeAmendLeaveModal()" class="text-gray-400 hover:text-gray-600 transition-colors"><span class="material-symbols-outlined">close</span></button>
        </div>
        <div class="p-5 overflow-y-auto max-h-[70vh]">
            <form id="amendLeaveForm" method="POST" action="{{ $postUrl }}" class="space-y-4">
                @csrf
                <input type="hidden" name="action" value="amendLeave" />
                <input type="hidden" name="leaveId" id="amend-leaveId" value="" />
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Leave Type</label>
                    <select name="leaveType" id="amend-leave-type" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required>
                        <option value="AL">Annual Leave (AL)</option>
                        <option value="MC">Medical Leave (MC)</option>
                        <option value="EL">Emergency Leave (EL)</option>
                        <option value="HL">Hospitalization / Hajj Leave (HL)</option>
                        <option value="UL">Unpaid Leave (UL)</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Start Date</label>
                        <input type="date" name="startDate" id="amend-leave-start" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">End Date</label>
                        <input type="date" name="endDate" id="amend-leave-end" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required />
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Total Days (Working Days Deducted)</label>
                    <input type="number" name="totalDays" id="amend-leave-days" min="1" max="90" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Remarks / Note</label>
                    <textarea name="remarks" id="amend-leave-remarks" rows="2" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2"></textarea>
                </div>
                <div class="bg-amber-50/70 p-3 rounded-lg border border-amber-200">
                    <label class="block text-xs font-bold text-amber-900 mb-1">Reason for Amendment <span class="text-red-500">* (Mandatory)</span></label>
                    <textarea name="amendmentReason" id="amend-leave-reason" rows="2" class="w-full text-sm rounded border-amber-300 focus:border-amber-600 focus:ring-amber-200 p-2 bg-white" placeholder="Provide audit justification for amending this approved leave..." required></textarea>
                </div>
                <label class="flex items-start gap-2 text-xs text-gray-700 cursor-pointer" for="amend-leave-over">
                    <input type="checkbox" name="allowOverBalance" id="amend-leave-over" value="1" class="mt-0.5 rounded border-gray-300" />
                    <span><strong>Allow over balance</strong> &ndash; save even if Annual or Medical Leave does not cover the days (recorded in the audit log).</span>
                </label>
            </form>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 bg-gray-50">
            <button type="button" onclick="closeAmendLeaveModal()" class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 transition-colors">Cancel</button>
            <button type="button" onclick="submitAmendLeaveForm()" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold shadow-sm transition-colors flex items-center gap-1 cursor-pointer">
                <span class="material-symbols-outlined text-[14px]">save</span> Save &amp; Reconcile
            </button>
        </div>
    </div>
</div>

<!-- AMEND CLAIM MODAL (FOR APPROVED CLAIM RECORDS) -->
<div id="amendClaimModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between bg-surface-container-lowest">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-full bg-amber-50 flex items-center justify-center text-amber-600"><span class="material-symbols-outlined text-[18px]">receipt_long</span></div>
                <div>
                    <h3 class="font-bold text-gray-900 text-sm">Amend Approved Claim Record</h3>
                    <p class="text-xs text-gray-500">Record <span id="amend-claim-id-text" class="font-mono"></span> &bull; Historical amendment audit</p>
                </div>
            </div>
            <button type="button" onclick="closeAmendClaimModal()" class="text-gray-400 hover:text-gray-600 transition-colors"><span class="material-symbols-outlined">close</span></button>
        </div>
        <div class="p-5 overflow-y-auto max-h-[70vh]">
            <form id="amendClaimForm" method="POST" action="{{ $postUrl }}" class="space-y-4">
                @csrf
                <input type="hidden" name="action" value="amendClaim" />
                <input type="hidden" name="claimId" id="amend-claimId" value="" />
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Claim Type</label>
                        <select name="claimType" id="amend-claim-type" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required>
                            @foreach (['MEDICAL', 'ACCOMMODATION', 'PURCHASE', 'DENTAL', 'OPTICAL', 'TRANSPORT', 'MILEAGE', 'MEAL', 'ADVANCE', 'ENTERTAINMENT', 'OTHERS'] as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Approved Amount (RM)</label>
                        <input type="number" step="0.01" min="0" name="amount" id="amend-claim-amount" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2 font-mono font-bold" required />
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Claim / Expense Date</label>
                    <input type="date" name="purchaseDate" id="amend-claim-date" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" required />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Description / Remarks</label>
                    <textarea name="remarks" id="amend-claim-remarks" rows="2" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2"></textarea>
                </div>
                <div class="bg-amber-50/70 p-3 rounded-lg border border-amber-200">
                    <label class="block text-xs font-bold text-amber-900 mb-1">Reason for Amendment <span class="text-red-500">* (Mandatory)</span></label>
                    <textarea name="amendmentReason" id="amend-claim-reason" rows="2" class="w-full text-sm rounded border-amber-300 focus:border-amber-600 focus:ring-amber-200 p-2 bg-white" placeholder="Provide audit justification for amending this approved claim..." required></textarea>
                </div>
            </form>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 bg-gray-50">
            <button type="button" onclick="closeAmendClaimModal()" class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 transition-colors">Cancel</button>
            <button type="button" onclick="submitAmendClaimForm()" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold shadow-sm transition-colors flex items-center gap-1 cursor-pointer">
                <span class="material-symbols-outlined text-[14px]">save</span> Save Changes
            </button>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('assets/js/details-modal.js') }}"></script>
<script>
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

    // ── Category Tab Switching (Unified Interactive Metric Cards) ───────────
    function switchCategory(cat) {
        if (!cat) cat = 'attendance';
        if (cat === 'activities') cat = 'outstation';
        if (cat === 'bank') cat = 'banking';

        document.querySelectorAll('.category-section').forEach(function(sec) {
            if (cat === 'all' || sec.id === 'section-' + cat) {
                sec.classList.remove('hidden');
            } else {
                sec.classList.add('hidden');
            }
        });

        // The status filter keeps the tab that is open. The server stores the choice and shows the clean address.
        document.querySelectorAll('[data-status-link]').forEach(function(a) {
            a.href = {{ \Illuminate\Support\Js::from(route('admin.approvals.index')) }} + '?category=' + encodeURIComponent(cat) + '&status=' + encodeURIComponent(a.dataset.statusLink);
        });

        ['attendance', 'claims', 'leaves', 'cancellations', 'outstation', 'statutory', 'banking', 'transfers'].forEach(function(t) {
            const btn = document.getElementById('tab-' + t);
            if (!btn) return;
            const title = btn.querySelector('.tab-title');
            const icon = btn.querySelector('.tab-icon');
            const count = btn.querySelector('.tab-count');
            const sub = btn.querySelector('.tab-subtitle');

            if (t === cat) {
                btn.className = "flex-shrink-0 w-48 p-4 text-left border-2 rounded-xl transition-all duration-200 border-primary bg-red-50 shadow-sm cursor-pointer";
                if (title) title.className = "text-sm font-bold text-primary tab-title";
                if (icon) icon.className = "w-5 h-5 text-primary tab-icon";
                if (count) count.className = "text-2xl font-extrabold text-gray-900 tab-count";
                if (sub) sub.className = "text-xs text-red-700/80 mt-1 tab-subtitle";
            } else {
                btn.className = "flex-shrink-0 w-48 p-4 text-left border border-gray-200 rounded-xl bg-white hover:border-red-300 hover:shadow-md transition-all duration-200 group cursor-pointer";
                if (title) title.className = "text-sm font-semibold text-gray-500 group-hover:text-primary tab-title";
                if (icon) icon.className = "w-5 h-5 text-gray-400 group-hover:text-primary tab-icon";
                if (count) count.className = "text-2xl font-extrabold text-gray-700 tab-count";
                if (sub) sub.className = "text-xs text-gray-400 mt-1 tab-subtitle";
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        switchCategory({{ \Illuminate\Support\Js::from($currentCategory !== '' ? $currentCategory : 'attendance') }});
    });

    // ── View Details modals (shared GlosevModal, same look as the Approval page) ──
    function openModal(claimId) {
        const src = document.getElementById('claim-body-' + claimId);
        if (!src) {
            console.warn('Claim details content not found for claimId:', claimId);
            return;
        }

        GlosevModal.open({
            title: src.getAttribute('data-title') || 'Claim Details',
            badge: GlosevModal.claimStatus(src.getAttribute('data-status')),
            body: src.innerHTML,
            onOpen: function (modalBody) {
                const originEl = modalBody.querySelector('.origin-text-class');
                const destEl = modalBody.querySelector('.dest-text-class');
                const originText = originEl ? originEl.innerText.trim() : '';
                const destText = destEl ? destEl.innerText.trim() : '';

                const mapContainer = modalBody.querySelector('.modal-route-map');
                if (mapContainer) {
                    mapContainer.innerHTML = '';
                    if (originText && destText && originText !== 'N/A' && destText !== 'N/A') {
                        setTimeout(() => { GlosevModal.renderRoute(originText, destText, mapContainer, mapContainer.getAttribute('data-trip')); }, 150);
                    } else {
                        mapContainer.innerHTML = '<div class="p-4 text-center text-xs text-gray-400">No route coordinates specified for this claim.</div>';
                    }
                }
            }
        });
    }

    // Generic details (Leaves / Outstation / Activities)
    function openDetailsModal(button) {
        GlosevModal.open({
            title: 'Application Details',
            body: GlosevModal.requestBody(button, {
                contextPath: '',
                defaultEmployee: {{ $js($fallbackName) }},
                employeeSub: button.getAttribute('data-job'),
                dateLabel: 'Dates',
                valueLabel: 'Duration / Category',
                activityTitle: {{ $js($ceo.'Activity') }},
                remarksLabel: 'Details / Remarks',
                attachText: 'View Attachment',
                useAudit: true,
                useConflicts: true
            })
        });
    }

    // The amend dialogs keep their own backdrop / Escape handling (View Details handles itself)
    document.addEventListener('click', function(e) {
        if (e.target && e.target.id === 'amendLeaveModal' && typeof closeAmendLeaveModal === 'function') closeAmendLeaveModal();
        if (e.target && e.target.id === 'amendClaimModal' && typeof closeAmendClaimModal === 'function') closeAmendClaimModal();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (typeof closeAmendActivityModal === 'function') closeAmendActivityModal();
            if (typeof closeAmendLeaveModal === 'function') closeAmendLeaveModal();
            if (typeof closeAmendClaimModal === 'function') closeAmendClaimModal();
        }
    });
</script>

<!-- Google Maps Platform: Maps JavaScript API with Places Library -->
<script async defer src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($mapsKey) }}&libraries=places"></script>

@if ($isSuperadmin)
<script>
    function openAmendActivityModal(id, name, date, start, end, loc, client, details) {
        document.getElementById('amend-activityId').value = id;
        document.getElementById('amend-modal-id-text').innerText = '#' + id;
        document.getElementById('amend-activityName').value = name;
        document.getElementById('amend-activityDate').value = date;
        document.getElementById('amend-startTime').value = start;
        document.getElementById('amend-endTime').value = end;
        document.getElementById('amend-location').value = loc;
        document.getElementById('amend-clientName').value = client;
        document.getElementById('amend-activityDetails').value = details;
        const modal = document.getElementById('amendActivityModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeAmendActivityModal() {
        const modal = document.getElementById('amendActivityModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>
@endif

@if ($isSuperadmin || $isHrAdmin)
<script>
    function openAmendLeaveModal(id, type, start, end, days, remarks) {
        document.getElementById('amend-leaveId').value = id;
        document.getElementById('amend-leave-id-text').innerText = '#' + id;
        const typeSelect = document.getElementById('amend-leave-type');
        if (typeSelect) {
            const rawType = (type || '').trim().toUpperCase();
            for (let i = 0; i < typeSelect.options.length; i++) {
                const optVal = typeSelect.options[i].value.toUpperCase();
                const optText = typeSelect.options[i].text.toUpperCase();
                if (optVal === rawType || optText.includes(rawType) ||
                    (rawType.includes('ANNUAL') && optVal === 'AL') ||
                    (rawType.includes('MEDIC') && optVal === 'MC') ||
                    (rawType.includes('EMERG') && optVal === 'EL') ||
                    (rawType.includes('HOSP') && optVal === 'HL') ||
                    (rawType.includes('HAJJ') && optVal === 'HL') ||
                    (rawType.includes('UNPAID') && optVal === 'UL')) {
                    typeSelect.selectedIndex = i;
                    break;
                }
            }
        }
        document.getElementById('amend-leave-start').value = start || '';
        document.getElementById('amend-leave-end').value = end || '';
        document.getElementById('amend-leave-days').value = days || '1';
        document.getElementById('amend-leave-remarks').value = remarks || '';
        document.getElementById('amend-leave-reason').value = '';
        document.getElementById('amend-leave-over').checked = false;
        const modal = document.getElementById('amendLeaveModal');
        if (modal) { modal.classList.remove('hidden'); modal.classList.add('flex'); }
    }
    function closeAmendLeaveModal() {
        const modal = document.getElementById('amendLeaveModal');
        if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
    }
    function submitAmendLeaveForm() {
        const reason = document.getElementById('amend-leave-reason').value;
        if (!reason || reason.trim() === '') {
            alert('Reason for Amendment is mandatory.');
            document.getElementById('amend-leave-reason').focus();
            return;
        }
        document.getElementById('amendLeaveForm').submit();
    }

    function openAmendClaimModal(id, type, amount, date, remarks) {
        document.getElementById('amend-claimId').value = id;
        document.getElementById('amend-claim-id-text').innerText = '#' + id;
        const typeSelect = document.getElementById('amend-claim-type');
        if (typeSelect) {
            for (let i = 0; i < typeSelect.options.length; i++) {
                if (typeSelect.options[i].value.toUpperCase() === (type || '').toUpperCase()) {
                    typeSelect.selectedIndex = i;
                    break;
                }
            }
        }
        document.getElementById('amend-claim-amount').value = amount || '0.00';
        document.getElementById('amend-claim-date').value = date || '';
        document.getElementById('amend-claim-remarks').value = remarks || '';
        document.getElementById('amend-claim-reason').value = '';
        const modal = document.getElementById('amendClaimModal');
        if (modal) { modal.classList.remove('hidden'); modal.classList.add('flex'); }
    }
    function closeAmendClaimModal() {
        const modal = document.getElementById('amendClaimModal');
        if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
    }
    function submitAmendClaimForm() {
        const reason = document.getElementById('amend-claim-reason').value;
        if (!reason || reason.trim() === '') {
            alert('Reason for Amendment is mandatory.');
            document.getElementById('amend-claim-reason').focus();
            return;
        }
        document.getElementById('amendClaimForm').submit();
    }

    // Auto-calculate working days between start and end date
    const leaveStartInput = document.getElementById('amend-leave-start');
    const leaveEndInput = document.getElementById('amend-leave-end');
    if (leaveStartInput && leaveEndInput) {
        function autoCalcWorkingDays() {
            if (!leaveStartInput.value || !leaveEndInput.value || leaveEndInput.value < leaveStartInput.value) return;
            fetch(@json(route('leave.workingDays')) + '?startDate=' +
                  encodeURIComponent(leaveStartInput.value) + '&endDate=' + encodeURIComponent(leaveEndInput.value))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        document.getElementById('amend-leave-days').value = data.workingDays > 0 ? data.workingDays : 1;
                    }
                })
                .catch(function (err) { console.warn('Could not calculate working days:', err); });
        }
        leaveStartInput.addEventListener('change', autoCalcWorkingDays);
        leaveEndInput.addEventListener('change', autoCalcWorkingDays);
    }
</script>
@endif
@endpush
