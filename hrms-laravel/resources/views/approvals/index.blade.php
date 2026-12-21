{{-- Replaces: hrms-java/HRMS/web/supervisor_approvals.jsp --}}
@extends('layouts.app')

@php
    $toastBg = ($toastType ?? 'success') === 'error'
        ? 'bg-error-container border-outline-variant text-on-error-container'
        : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed';
    $toastIcon = ($toastType ?? 'success') === 'error' ? 'error' : 'check_circle';
    $money = fn ($value) => \App\Services\ClaimService::money((string) $value) ?? '0.00';
    $leaveLabel = fn ($type) => match ($type) {
        'AL' => 'Annual Leave', 'MC' => 'Medical Leave', 'EL' => 'Emergency Leave',
        'UL' => 'Unpaid Leave', 'HL' => 'Hajj Leave', default => $type,
    };
    $statusBadge = function ($status) {
        return match ($status) {
            'EXPIRED' => ['inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-300', 'Expired', 'bg-slate-400'],
            'PENDING_VERIFICATION' => ['inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200', 'Verify Receipt', null],
            default => ['inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-700 border-amber-200', 'Pending', 'bg-amber-500'],
        };
    };
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/details-modal.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/action-slots.css') }}" />
    <style>
        /* ── Phones: every approval table turns into a list of cards ── */
        .tab-btn { white-space: nowrap; }
        @media (max-width: 767px) {
            .resp-stack, .resp-stack tbody, .resp-stack tr, .resp-stack td { display: block; width: 100%; }
            .resp-stack thead { display: none; }
            .resp-stack tbody { padding: 12px; }
            .resp-stack tbody tr {
                position: relative; background: #fff; border: 1px solid #e4beb9; border-radius: 12px;
                padding: 14px 14px 12px; margin-bottom: 12px;
            }
            .resp-stack tbody tr:last-child { margin-bottom: 0; }
            .resp-stack td {
                padding: 6px 0 !important; text-align: left !important; white-space: normal !important;
                display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
            }
            .resp-stack td[data-label]:not([data-label=""])::before {
                content: attr(data-label); flex: 0 0 38%; max-width: 38%;
                font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #5f5e5e; padding-top: 2px;
            }
            .resp-stack td > * { min-width: 0; }
            /* the select-box sits in the card's top-right corner */
            .resp-stack td[data-label=""] { position: absolute; top: 10px; right: 10px; width: auto; padding: 0 !important; z-index: 1; }
            .resp-stack td[data-label=""] input[type=checkbox] { width: 20px; height: 20px; }
            /* employee name is the card title */
            .resp-stack td[data-label="Employee"] { display: block; padding: 0 36px 8px 0 !important; border-bottom: 1px solid #eeeeee; margin-bottom: 4px; font-size: 15px; }
            .resp-stack td[data-label="Employee"]::before { display: none; }
            .resp-stack td[data-label="Action"] { display: block; border-top: 1px solid #eeeeee; margin-top: 8px; padding-top: 12px !important; }
            .resp-stack td[data-label="Action"]::before { display: none; }
            .resp-stack .act-cell { display: flex; flex-wrap: wrap; justify-content: stretch; gap: 8px; }
            .resp-stack .act-slot { flex: 1 1 auto; width: auto !important; }
            .resp-stack .act-slot:empty { display: none; }
            .resp-stack .act-slot > button { width: 100%; min-height: 40px; justify-content: center; }
            .resp-stack .act-w-view { flex-basis: 100%; }
            .resp-stack td[colspan] { display: block; text-align: center !important; }
            .resp-stack td[colspan]::before { display: none; }
            .widget-header { flex-wrap: wrap; gap: 12px; }
            .widget-header > button { width: 100%; justify-content: center; }
        }
    </style>
@endpush

@section('content')
@if ($toast !== null)
<div id="dashToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border text-body-md font-semibold
            max-w-sm w-[calc(100%-2rem)] {{ $toastBg }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $toastIcon }}</span>
    <span class="flex-1">{{ $toast }}</span>
    <button onclick="document.getElementById('dashToast').classList.add('toast-hidden')"
            aria-label="Dismiss notification"
            class="appearance-none ml-auto hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif

        <!-- Header & Tabs -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-md mb-xl">
            <div>
                <h1 class="font-display-lg text-display-lg text-on-surface tracking-tight leading-tight mb-xs">Approval Hub</h1>
                <p class="font-body-lg text-body-lg text-secondary">Review and action pending requests from your team.</p>
            </div>
        </div>

        <!-- ──────────────── APPROVAL CONTAINER (category bar + sections) ──────────────── -->
        <div class="widget-card mb-xl">
            <!-- Category bar -->
            <div class="px-lg py-md border-b border-outline-variant bg-surface-container-lowest">
                <div class="flex items-center bg-surface-container-highest p-[4px] rounded-xl border border-outline-variant shadow-soft w-fit max-w-full overflow-x-auto">
                <button type="button" onclick="showTab('leaves')" id="tab-leaves" class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors text-brand-600 bg-red-50">Leaves</button>
                <button type="button" onclick="showTab('claims')" id="tab-claims" class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors text-secondary hover:text-on-surface">Claims</button>
                <button type="button" onclick="showTab('activities')" id="tab-activities" class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors text-secondary hover:text-on-surface">Activities</button>
                <button type="button" onclick="showTab('transfers')" id="tab-transfers" class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors text-secondary hover:text-on-surface">Pending Transfer ({{ $pendingTransfersCount ?? 0 }})</button>
            </div>
            </div>

        <!-- ──────────────── PENDING LEAVES ──────────────── -->
        <section id="section-leaves" class="block">
            <form action="{{ route('approvals.bulk') }}" method="POST" id="form-leaves">
                @csrf
                <input type="hidden" name="action" value="bulkApprove">
                <input type="hidden" name="type" value="leave">

                <div class="widget-header flex justify-between items-center">
                    <div>
                        <h2 class="font-headline-md text-headline-md text-on-surface">Pending Leaves</h2>
                        <p class="font-body-md text-body-md text-secondary mt-[2px]">Includes normal PENDING and MC slip-uploaded PENDING_VERIFICATION requests.</p>
                    </div>
                    <button type="submit" class="btn-primary appearance-none shadow-sm">
                        <span class="material-symbols-outlined text-[18px]">done_all</span> Approve Selected
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse resp-stack">
                        <thead>
                            <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                                <th class="py-[14px] px-lg w-[40px] text-center">
                                    <input type="checkbox" onclick="toggleSelectAll(this, 'leave')" class="rounded border-outline-variant text-primary focus:ring-primary">
                                </th>
                                <th class="py-[14px] px-lg">Employee</th>
                                <th class="py-[14px] px-lg">Leave Type</th>
                                <th class="py-[14px] px-lg">Date Range</th>
                                <th class="py-[14px] px-lg text-center">Working Days</th>
                                <th class="py-[14px] px-lg text-center">Status</th>
                                <th class="py-[14px] px-lg text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                            @forelse ($pendingLeaves as $req)
                                @php
                                    $flags = $conflictFlags['leave_'.$req->id] ?? [];
                                    [$badgeClass, $badgeText, $badgeDot] = $statusBadge($req->status);
                                    $start = \Illuminate\Support\Carbon::parse($req->start_date)->format('Y-m-d');
                                    $end = \Illuminate\Support\Carbon::parse($req->end_date)->format('Y-m-d');
                                @endphp
                                <tr class="hover:bg-surface-container-lowest transition-colors">
                                    <td data-label="" class="py-md px-lg align-middle text-center">
                                        <input type="checkbox" name="selectedIds[]" value="{{ $req->id }}" class="leave-checkbox rounded border-outline-variant text-primary focus:ring-primary">
                                    </td>
                                    <td data-label="Employee" class="py-md px-lg align-middle">
                                        <p class="font-semibold text-on-surface">{{ $req->employee_name }}</p>
                                    </td>
                                    <td data-label="Leave Type" class="py-md px-lg align-middle font-semibold">
                                        <div class="flex items-center gap-[10px]">
                                            <span class="w-2.5 h-2.5 rounded-full {{ $req->leave_type == 'MC' ? 'bg-tertiary' : ($req->leave_type == 'EL' ? 'bg-secondary' : 'bg-primary') }}"></span>
                                            {{ $leaveLabel($req->leave_type) }}
                                        </div>
                                        @if (! empty($req->mc_slip_url))
                                            <a href="{{ url('/uploads/'.$req->mc_slip_url) }}" target="_blank"
                                               class="text-primary font-normal text-body-sm hover:underline flex items-center gap-xs mt-xs">
                                                <span class="material-symbols-outlined text-[14px]">attach_file</span>
                                                View MC Slip
                                            </a>
                                        @endif
                                    </td>
                                    <td data-label="Date Range" class="py-md px-lg align-middle text-secondary whitespace-nowrap">
                                        {{ $start }} &ndash; {{ $end }}
                                    </td>
                                    <td data-label="Working Days" class="py-md px-lg align-middle text-center font-semibold">
                                        {{ (int) $req->total_days }} Day(s)
                                    </td>
                                    <td data-label="Status" class="py-md px-lg align-middle text-center">
                                        <span class="{{ $badgeClass }}">
                                            @if ($badgeDot)<span class="w-1.5 h-1.5 rounded-full {{ $badgeDot }}"></span>@endif
                                            {{ $badgeText }}
                                        </span>
                                    </td>
                                    <td data-label="Action" class="py-md px-lg align-middle text-right whitespace-nowrap">
                                        <div class="act-cell">
                                            <span class="act-slot act-w-view">
                                                <button type="button"
                                                    class="px-3 py-1 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-md font-medium text-sm transition-colors"
                                                    data-emp="{{ $req->employee_name }}"
                                                    data-dates="{{ $start }} to {{ $end }}"
                                                    data-amount="{{ (int) $req->total_days }} Days"
                                                    data-remarks="{{ $req->remarks }}"
                                                    data-file="{{ $req->mc_slip_url }}"
                                                    data-conflicts="{{ implode('|||', $flags) }}"
                                                    onclick="openDetailsModal(this)">View Details</button>
                                            </span>
                                            @if ($req->status === 'EXPIRED')
                                                <span class="act-slot act-w-approve"><span class="text-xs font-medium text-slate-400 italic">Expired</span></span>
                                                <span class="act-slot act-w-reject"></span>
                                            @else
                                                <span class="act-slot act-w-approve"><button type="button" onclick="submitSingle('leave', '{{ $req->id }}', 'Approve')" class="btn-primary appearance-none !px-3 !py-1 text-xs">Approve</button></span>
                                                <span class="act-slot act-w-reject"><button type="button" onclick="submitSingle('leave', '{{ $req->id }}', 'Reject')" class="btn-secondary appearance-none !px-3 !py-1 text-xs text-error hover:bg-error-container border-error">Reject</button></span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-xl text-center text-secondary">
                                        No pending leave requests.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </section>

        <!-- ──────────────── PENDING CLAIMS ──────────────── -->
        <section id="section-claims" class="hidden">
            <form action="{{ route('approvals.bulk') }}" method="POST" id="form-claims">
                @csrf
                <input type="hidden" name="action" value="bulkApprove">
                <input type="hidden" name="type" value="claim">

                <div class="widget-header flex justify-between items-center">
                    <div>
                        <h2 class="font-headline-md text-headline-md text-on-surface">Pending Claims</h2>
                    </div>
                    <button type="submit" class="btn-primary appearance-none shadow-sm">
                        <span class="material-symbols-outlined text-[18px]">done_all</span> Approve Selected
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse resp-stack">
                        <thead>
                            <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                                <th class="py-[14px] px-lg w-[40px] text-center">
                                    <input type="checkbox" onclick="toggleSelectAll(this, 'claim')" class="rounded border-outline-variant text-primary focus:ring-primary">
                                </th>
                                <th class="py-[14px] px-lg">Employee</th>
                                <th class="py-[14px] px-lg">Claim Type</th>
                                <th class="py-[14px] px-lg">Amount</th>
                                <th class="py-[14px] px-lg">Remarks</th>
                                <th class="py-[14px] px-lg text-center">Status</th>
                                <th class="py-[14px] px-lg text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                            @forelse ($pendingClaims as $req)
                                @php
                                    [$badgeClass, $badgeText, $badgeDot] = $statusBadge($req->status);
                                    $purchase = $req->purchase_date?->format('Y-m-d');
                                @endphp
                                <tr class="hover:bg-surface-container-lowest transition-colors">
                                    <td data-label="" class="py-md px-lg align-middle text-center">
                                        <input type="checkbox" name="selectedIds[]" value="{{ $req->id }}" class="claim-checkbox rounded border-outline-variant text-primary focus:ring-primary">
                                    </td>
                                    <td data-label="Employee" class="py-md px-lg align-middle font-semibold">
                                        {{ $req->employee_name }}
                                    </td>
                                    <td data-label="Claim Type" class="py-md px-lg align-middle font-semibold">
                                        <div class="flex items-center gap-[10px]">
                                            <span class="w-2.5 h-2.5 rounded-full bg-primary"></span>
                                            {{ $req->typeLabel() }}
                                        </div>
                                        @if ($req->isAdvance())
                                            <span class="text-secondary font-normal text-body-sm">
                                                (Advance: requires receipt after approval)
                                            </span>
                                        @endif
                                    </td>
                                    <td data-label="Amount" class="py-md px-lg align-middle text-on-surface font-bold">
                                        RM {{ $req->amount }}
                                    </td>
                                    <td data-label="Remarks" class="py-md px-lg align-middle text-secondary max-w-xs break-words">
                                        {{ $req->remarks }}
                                    </td>
                                    <td data-label="Status" class="py-md px-lg align-middle text-center">
                                        <span class="{{ $badgeClass }}">
                                            @if ($badgeDot)<span class="w-1.5 h-1.5 rounded-full {{ $badgeDot }}"></span>@endif
                                            {{ $badgeText }}
                                        </span>
                                    </td>
                                    <td data-label="Action" class="py-md px-lg align-middle text-right whitespace-nowrap">
                                        <div class="inline-flex gap-sm items-center justify-end w-full">
                                            <button type="button"
                                                    class="px-3 py-1 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-md font-medium text-sm transition-colors"
                                                    data-claimid="{{ $req->id }}"
                                                    data-emp="{{ $req->employee_name }}"
                                                    data-dates="{{ $purchase ?? 'N/A' }}"
                                                    data-purchasedate="{{ $purchase }}"
                                                    data-amount="RM {{ $req->amount }}"
                                                    data-remarks="{{ $req->remarks }}"
                                                    data-file="{{ $req->receipt_url }}"
                                                    data-claimtype="{{ $req->claim_type }}"
                                                    data-origin="{{ $req->origin }}"
                                                    data-destination="{{ $req->destination }}"
                                                    data-distance="{{ $req->total_distance }}"
                                                    data-tolls="RM {{ $req->totalTolls() }}"
                                                    onclick="openModal('{{ $req->id }}')">View Details</button>
                                            <button type="button" onclick="submitSingle('claim', '{{ $req->id }}', 'Approve')" class="btn-primary appearance-none !px-3 !py-1 text-xs">Approve</button>
                                            <button type="button" onclick="submitSingle('claim', '{{ $req->id }}', 'Reject')" class="btn-secondary appearance-none !px-3 !py-1 text-xs text-error hover:bg-error-container border-error">Reject</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-xl text-center text-secondary">
                                        No pending claim requests.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </section>

        <!-- ──────────────── PENDING ACTIVITY REPORTS ──────────────── -->
        <section id="section-activities" class="hidden">
            <form action="{{ route('approvals.bulk') }}" method="POST" id="form-activities">
                @csrf
                <input type="hidden" name="action" value="bulkApprove">
                <input type="hidden" name="type" value="activity">

                <div class="widget-header flex justify-between items-center">
                    <div>
                        <h2 class="font-headline-md text-headline-md text-on-surface">Pending Activity Reports</h2>
                    </div>
                    <button type="submit" class="btn-primary appearance-none shadow-sm">
                        <span class="material-symbols-outlined text-[18px]">done_all</span> Approve Selected
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse resp-stack">
                        <thead>
                            <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                                <th class="py-[14px] px-lg w-[40px] text-center">
                                    <input type="checkbox" onclick="toggleSelectAll(this, 'activity')" class="rounded border-outline-variant text-primary focus:ring-primary">
                                </th>
                                <th class="py-[14px] px-lg">Employee</th>
                                <th class="py-[14px] px-lg">Category</th>
                                <th class="py-[14px] px-lg">Date</th>
                                <th class="py-[14px] px-lg">Details</th>
                                <th class="py-[14px] px-lg text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                            @forelse ($pendingActivities as $req)
                                @php
                                    $flags = $conflictFlags['activity_'.$req->id] ?? [];
                                    $date = $req->activity_date?->format('Y-m-d');
                                @endphp
                                <tr class="hover:bg-surface-container-lowest transition-colors">
                                    <td data-label="" class="py-md px-lg align-middle text-center">
                                        <input type="checkbox" name="selectedIds[]" value="{{ $req->id }}" class="activity-checkbox rounded border-outline-variant text-primary focus:ring-primary">
                                    </td>
                                    <td data-label="Employee" class="py-md px-lg align-middle">
                                        <span class="font-semibold text-on-surface">{{ $req->employee_name }}</span>
                                    </td>
                                    <td data-label="Category" class="py-md px-lg align-middle font-semibold flex items-center gap-[10px]">
                                        <span class="w-2.5 h-2.5 rounded-full bg-primary"></span>
                                        {{ $req->category }}
                                    </td>
                                    <td data-label="Date" class="py-md px-lg align-middle text-secondary whitespace-nowrap">
                                        {{ $date }}
                                    </td>
                                    <td data-label="Details" class="py-md px-lg align-middle text-secondary">
                                        {{ $req->activity_details }}
                                    </td>
                                    <td data-label="Action" class="py-md px-lg align-middle text-right whitespace-nowrap">
                                        <div class="inline-flex gap-sm items-center justify-end w-full">
                                            <button type="button"
                                                    class="px-3 py-1 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-md font-medium text-sm transition-colors"
                                                    data-type="activity"
                                                    data-emp="{{ $req->employee_name }}"
                                                    data-date="{{ $date }}"
                                                    data-dates="{{ $date }}"
                                                    data-start-time="{{ $req->start_time }}"
                                                    data-end-time="{{ $req->end_time }}"
                                                    data-time="{{ $req->formattedTime() }}"
                                                    data-category="{{ $req->categoryLabel() }}"
                                                    data-title="{{ $req->activity_name }}"
                                                    data-location="{{ $req->location }}"
                                                    data-client="{{ $req->client_name }}"
                                                    data-amount="{{ $req->formattedTime() }}"
                                                    data-remarks="{{ $req->activity_details }}"
                                                    data-file="{{ $req->document_url }}"
                                                    data-conflicts="{{ implode('|||', $flags) }}"
                                                    onclick="openDetailsModal(this)">View Details</button>
                                            <button type="button" onclick="submitSingle('activity', '{{ $req->id }}', 'Approve')" class="btn-primary appearance-none !px-3 !py-1 text-xs">Approve</button>
                                            <button type="button" onclick="submitSingle('activity', '{{ $req->id }}', 'Reject')" class="btn-secondary appearance-none !px-3 !py-1 text-xs text-error hover:bg-error-container border-error">Reject</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-xl text-center text-secondary">
                                        No pending activity reports.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </form>
        </section>

        <!-- ──────────────── PENDING TRANSFER (CASH ADVANCES T-MINUS 2 DAYS) ──────────────── -->
        <section id="section-transfers" class="hidden">
            <div class="widget-header flex justify-between items-center">
                <div>
                    <h2 class="font-headline-md text-headline-md text-on-surface">Pending Transfer (Cash Advances &mdash; T-Minus 2 Days)</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">Approved Cash Advances scheduled for use 2 days from today requiring Finance transfer.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse resp-stack">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Employee</th>
                            <th class="py-[14px] px-lg">Department</th>
                            <th class="py-[14px] px-lg text-right">Amount</th>
                            <th class="py-[14px] px-lg">Proposed Date of Use</th>
                            <th class="py-[14px] px-lg">Purpose / Remarks</th>
                            <th class="py-[14px] px-lg text-center">Transfer Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($pendingTransfers as $tr)
                            <tr class="hover:bg-surface-container-lowest transition-colors">
                                <td data-label="Employee" class="py-md px-lg font-semibold">{{ $tr->employee_name }}</td>
                                <td data-label="Department" class="py-md px-lg text-secondary">{{ $tr->department_name }}</td>
                                <td data-label="Amount" class="py-md px-lg text-right font-semibold text-primary">RM {{ $money($tr->amount) }}</td>
                                <td data-label="Proposed Date of Use" class="py-md px-lg font-semibold">{{ $tr->proposed_date ?? $tr->purchase_date }}</td>
                                <td data-label="Purpose / Remarks" class="py-md px-lg text-secondary max-w-xs truncate">{{ $tr->remarks }}</td>
                                <td data-label="Transfer Status" class="py-md px-lg text-center">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-800 border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Pending Transfer (T-2 Days)
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-xl text-center text-secondary">
                                    No cash advances requiring transfer today (T-Minus 2 Days).
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        </div>
@endsection

@push('scripts')
<!-- ──────────────── HIDDEN FORM FOR SINGLE ITEM ACTIONS ──────────────── -->
<form id="singleActionForm" action="{{ route('approvals.approve') }}" method="POST" class="hidden"
      data-approve="{{ route('approvals.approve') }}" data-reject="{{ route('approvals.reject') }}">
    @csrf
    <input type="hidden" name="type" id="singleType" value="">
    <input type="hidden" name="requestId" id="singleId" value="">
    <input type="hidden" name="action" id="singleAction" value="">
</form>

<!-- ──────────────── CLAIM DETAILS CONTENT (shown in the shared View Details modal) ──────────────── -->
<!-- The modal shell (overlay, header, footer, close behaviour) lives in assets/js/details-modal.js. -->
@foreach ($pendingClaims as $req)
@php
    $flags = $conflictFlags['claim_'.$req->id] ?? [];
    $purchase = $req->purchase_date?->format('Y-m-d');
@endphp
<div id="claim-body-{{ $req->id }}" class="hidden" data-title="{{ $req->typeLabel() }} Details">
            <div>
                <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Employee Name</p>
                <p class="font-body-lg text-body-lg text-on-surface font-semibold">{{ $req->employee_name }}</p>
                @if (count($flags) > 0)
                    <div class="mt-2 space-y-1">
                        @foreach ($flags as $cf)
                            <div class="bg-amber-50 text-amber-800 border border-amber-300 text-xs px-2.5 py-1 rounded-md flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-amber-600 text-[15px] shrink-0" style="font-variation-settings:'FILL' 1;">warning</span>
                                <span>{{ $cf }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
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
            <div>
                <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs">Remarks / Reason</p>
                <p class="font-body-md text-body-md text-on-surface bg-surface-container-lowest p-sm rounded-lg border border-outline-variant break-words">{{ ! empty($req->remarks) ? $req->remarks : 'No remarks provided.' }}</p>
            </div>

            @if ($req->claim_type === 'PURCHASE')
                <!-- Purchase Claim Items (claim_items) -->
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
                                <div class="mt-2 pt-2 border-t border-gray-200 text-xs text-gray-500">
                                    <span>Date: {{ $purchase ?? 'N/A' }}</span>
                                </div>
                            </div>
                        @empty
                            <div class="bg-gray-50 p-2.5 rounded-lg border border-gray-200 flex justify-between items-center text-sm">
                                <span class="text-gray-500 italic">No line items recorded for this claim</span>
                            </div>
                        @endforelse

                        <!-- Grand Total of all purchase items -->
                        <div class="bg-primary/5 p-3 rounded-lg border border-primary/20 flex justify-between items-center mt-3">
                            <span class="text-sm font-bold text-on-surface">Grand Total (All Items)</span>
                            <span class="text-base font-bold text-primary">RM {{ $req->items->isNotEmpty() ? $req->itemsTotal() : $money($req->amount) }}</span>
                        </div>
                    </div>

                    <!-- One receipt file covers every item in a Purchase claim -->
                    <div class="mt-3">
                        @if (! empty($req->receipt_url))
                            <a href="{{ url('/uploads/'.$req->receipt_url) }}" target="_blank"
                               class="gdm-btn appearance-none inline-flex items-center gap-xs no-underline">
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
                <!-- Mileage Details & Google Maps Route Preview -->
                <div class="flex flex-col gap-xs mt-xs">
                    <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-1">Mileage Verification</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50 p-3 rounded-lg border border-gray-200">
                        <div class="break-words">
                            <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Origin (Point A)</span>
                            <span class="origin-text-class text-sm font-semibold text-gray-900 block break-words">{{ $req->origin }}</span>
                        </div>
                        <div class="break-words">
                            <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Destination (Point B)</span>
                            <span class="dest-text-class text-sm font-semibold text-gray-900 block break-words">{{ $req->destination }}</span>
                        </div>
                        <div class="col-span-1 md:col-span-2 pt-2 border-t border-gray-200 flex justify-between items-center">
                            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Calculated Distance</span>
                            <span class="text-base font-bold text-red-600">{{ $req->total_distance }} KM</span>
                        </div>
                    </div>

                    <p class="font-label-sm text-label-sm text-secondary uppercase tracking-wider mt-3 mb-1">Route Map Preview</p>
                    <div class="modal-route-map w-full h-48 rounded-xl border border-gray-200 bg-gray-50 flex items-center justify-center">
                        <span class="text-xs text-secondary">Loading route preview...</span>
                    </div>

                    <!-- Dedicated Toll Expenses Container -->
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

                            <!-- Final calculated Grand Total row at the bottom of Toll Expenses section -->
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

<!-- ──────────────── SCRIPTS ──────────────── -->
<script src="{{ asset('assets/js/details-modal.js') }}"></script>
<script>
    function showTab(tabName) {
        // Hide all sections
        ['leaves', 'claims', 'activities', 'transfers'].forEach(function (name) {
            var sec = document.getElementById('section-' + name);
            if (sec) sec.classList.add('hidden');
        });

        // Reset all tabs to inactive styles
        document.querySelectorAll('.tab-btn').forEach(function (t) {
            t.className = 'tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors text-secondary hover:text-on-surface';
        });

        // Show active section
        var targetSec = document.getElementById('section-' + tabName);
        if (targetSec) targetSec.classList.remove('hidden');

        // Highlight active tab
        var activeTab = document.getElementById('tab-' + tabName);
        if (activeTab) {
            activeTab.className = 'tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors text-brand-600 bg-red-50';
        }
    }

    function toggleSelectAll(source, type) {
        document.querySelectorAll('.' + type + '-checkbox').forEach(function (cb) { cb.checked = source.checked; });
    }

    function submitSingle(type, id, action) {
        var form = document.getElementById('singleActionForm');
        document.getElementById('singleType').value = type;
        document.getElementById('singleId').value = id;
        document.getElementById('singleAction').value = action;
        form.action = action === 'Reject' ? form.getAttribute('data-reject') : form.getAttribute('data-approve');
        form.submit();
    }

    async function renderModalRoute(origin, destination, mapContainer) {
        if (!mapContainer) return;

        // Map Reset Logic: Clear container completely before instantiating new map
        mapContainer.innerHTML = '';

        if (typeof google === 'undefined' || !google.maps) {
            mapContainer.innerHTML = '<div class="p-4 text-center text-xs text-gray-500">Google Maps Platform API is loading or key is pending configuration.</div>';
            return;
        }

        if (!origin || !destination || origin.trim() === '' || destination.trim() === '' || origin.trim() === 'N/A' || destination.trim() === 'N/A') {
            mapContainer.innerHTML = '<div class="p-4 text-center text-xs text-gray-400">No route coordinates specified for this claim.</div>';
            return;
        }

        try {
            const { Map } = await google.maps.importLibrary("maps");
            const { Route } = await google.maps.importLibrary("routes");

            const map = new Map(mapContainer, {
                zoom: 7,
                center: { lat: 3.1390, lng: 101.6869 },
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true
            });

            const { routes } = await Route.computeRoutes({
                origin: origin.trim(),
                destination: destination.trim(),
                travelMode: 'DRIVING',
                fields: ['distanceMeters', 'path']
            });

            if (routes && routes.length > 0) {
                const primaryRoute = routes[0];

                if (typeof primaryRoute.createPolyline === 'function') {
                    primaryRoute.createPolyline({
                        map: map,
                        strokeColor: '#b7131a',
                        strokeWeight: 5
                    });
                } else if (primaryRoute.path) {
                    const { Polyline } = await google.maps.importLibrary("maps");
                    new Polyline({
                        path: primaryRoute.path,
                        map: map,
                        strokeColor: '#b7131a',
                        strokeWeight: 5
                    });
                }

                if (primaryRoute.viewport) {
                    map.fitBounds(primaryRoute.viewport);
                } else if (primaryRoute.bounds) {
                    map.fitBounds(primaryRoute.bounds);
                }
            } else {
                mapContainer.innerHTML = '<div class="p-4 text-center text-xs text-amber-600">No driving route found between these locations.</div>';
            }
        } catch (err) {
            console.warn('Supervisor Route.computeRoutes failed for modal:', err);
            // S19: the message comes from Google, show it as text only.
            var note = document.createElement('div');
            note.className = 'p-4 text-center text-xs text-amber-600';
            note.textContent = 'Unable to display route: ' + (err.message || 'Route lookup error');
            mapContainer.innerHTML = '';
            mapContainer.appendChild(note);
        }
    }

    // Claim details: the content is rendered server-side above; the shell is the shared GlosevModal
    function openModal(claimId) {
        const src = document.getElementById('claim-body-' + claimId);
        if (!src) {
            console.warn('Claim details content not found for claimId:', claimId);
            return;
        }

        GlosevModal.open({
            title: src.getAttribute('data-title') || 'Claim Details',
            body: src.innerHTML,
            onOpen: function (modalBody) {
                // Scoped to the open modal so a hidden/stale copy is never read
                const originEl = modalBody.querySelector('.origin-text-class');
                const destEl = modalBody.querySelector('.dest-text-class');
                const originText = originEl ? originEl.innerText.trim() : '';
                const destText = destEl ? destEl.innerText.trim() : '';

                const mapContainer = modalBody.querySelector('.modal-route-map');
                if (mapContainer) {
                    // Map Reset Logic: Ensure container is completely cleared before rendering
                    mapContainer.innerHTML = '';

                    if (originText && destText && originText !== 'N/A' && destText !== 'N/A') {
                        setTimeout(function () {
                            renderModalRoute(originText, destText, mapContainer);
                        }, 150);
                    } else {
                        mapContainer.innerHTML = '<div class="p-4 text-center text-xs text-gray-400">No route coordinates specified for this claim.</div>';
                    }
                }
            }
        });
    }

    // Modal open for Leave / Activity requests (general modal)
    function openDetailsModal(button) {
        const claimId = button.getAttribute('data-claimid');
        if (claimId && document.getElementById('claim-body-' + claimId)) {
            openModal(claimId);
            return;
        }

        GlosevModal.open({
            title: 'Request Details',
            body: GlosevModal.requestBody(button, {
                contextPath: '',
                usePurchaseDate: true,
                useConflicts: true
            })
        });
    }

    // Maintain active tab based on query param after redirects
    window.addEventListener('DOMContentLoaded', function () {
        showTab({{ \Illuminate\Support\Js::from($activeTab) }});
    });
</script>

<!-- Google Maps Platform: Maps JavaScript API with Places Library -->
<script async defer src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($mapsKey) }}&libraries=places"></script>
@endpush
