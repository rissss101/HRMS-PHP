{{-- Replaces: hrms-java/HRMS/web/leave/leave.jsp --}}
@extends('layouts.app')

@section('mainId', 'leaveMain')

@php
    // Balances come from LeaveBalanceService; remaining never shows below 0.
    $card = fn (string $type) => isset($balances[$type])
        ? [$balances[$type]->allocated, $balances[$type]->used] : [0, 0];
    [$alTotal, $alUsed] = $card('AL');
    [$mcTotal, $mcUsed] = $card('MC');
    [$elTotal, $elUsed] = $card('EL');
    [$hlTotal, $hlUsed] = $card('HL');
    $alBreakdown = isset($balances['AL']) ? $balances['AL']->breakdown() : '';
    $days = fn (float $value) => \App\Services\Balance::days($value);
    $minDateAl = today()->addDays(3)->format('Y-m-d');
    $minDateMcEl = today()->format('Y-m-d');
    $toast = $errorMsg ?? $successMsg;
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/details-modal.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/action-slots.css') }}" />

    <!-- jsPDF & AutoTable for Personal History PDF Export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
    <script>
        window.PERSONAL_PDF_CONFIG = {{ \Illuminate\Support\Js::from($pdfUser) }};
    </script>
    <script src="{{ asset('assets/js/pdf-utils.js') }}"></script>
@endpush

@section('content')
        <!-- Header -->
        <div class="flex flex-row items-center justify-between gap-md mb-md sm:mb-xl">
            <div>
                <h1 class="font-display-lg text-display-lg max-sm:!text-[1.5rem] max-sm:!leading-8 text-on-surface tracking-tight leading-tight sm:mb-xs">Leave Management</h1>
                <p class="hidden sm:block font-body-lg text-body-lg text-secondary">Manage and track your leave entitlement, submit requests, and review approval history.</p>
            </div>
            <div class="flex items-center gap-xs font-label-sm text-label-sm text-secondary bg-surface-container-lowest px-sm py-xs rounded-lg border border-outline-variant shadow-soft shrink-0 uppercase tracking-wider">
                <span class="w-2 h-2 rounded-full bg-tertiary" aria-hidden="true"></span>
                Cycle: {{ $currentYear }}
            </div>
        </div>

        <!-- Leave Balance Cards -->
        <section aria-label="Leave Balances" class="mb-md sm:mb-xl">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-md">

                <!-- Annual Leave -->
                <div class="stat-card max-sm:!p-3">
                    <div class="flex items-center justify-between mb-1 sm:mb-sm">
                        <span class="font-label-sm text-label-sm text-secondary uppercase">Annual Leave (AL)</span>
                        <div class="max-sm:hidden w-8 h-8 rounded-xl bg-primary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-primary text-[18px]" style="font-variation-settings:'FILL' 1;">beach_access</span>
                        </div>
                    </div>
                    <div class="flex items-baseline gap-xs">
                        <span class="font-display-lg text-display-lg max-sm:!text-[1.5rem] max-sm:!leading-8 text-on-surface">{{ $days(max(0, $alTotal - $alUsed)) }}</span>
                        <span class="font-body-md text-body-md text-secondary">/ {{ $days($alTotal) }} days</span>
                    </div>
                    <p class="font-label-sm text-label-sm text-secondary mt-xs">{{ $alBreakdown }}</p>
                    <p class="hidden sm:flex font-label-sm text-label-sm text-tertiary mt-sm items-center gap-[4px]">
                        <span class="material-symbols-outlined text-[16px]" style="font-variation-settings:'FILL' 1;">check_circle</span>
                        {{ $days(max(0, $alTotal - $alUsed)) }} days remaining
                    </p>
                </div>

                <!-- Medical Leave -->
                <div class="stat-card max-sm:!p-3">
                    <div class="flex items-center justify-between mb-1 sm:mb-sm">
                        <span class="font-label-sm text-label-sm text-secondary uppercase">Medical Leave (MC)</span>
                        <div class="max-sm:hidden w-8 h-8 rounded-xl bg-tertiary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-tertiary text-[18px]" style="font-variation-settings:'FILL' 1;">medical_services</span>
                        </div>
                    </div>
                    <div class="flex items-baseline gap-xs">
                        <span class="font-display-lg text-display-lg max-sm:!text-[1.5rem] max-sm:!leading-8 text-on-surface">{{ $days(max(0, $mcTotal - $mcUsed)) }}</span>
                        <span class="font-body-md text-body-md text-secondary">/ {{ $days($mcTotal) }} days</span>
                    </div>
                    <p class="hidden sm:flex font-label-sm text-label-sm text-secondary mt-sm items-center gap-[4px]">
                        <span class="material-symbols-outlined text-[16px]">info</span>
                        Upload your MC slip within 48 hours.
                    </p>
                </div>

                <!-- Emergency Leave -->
                <div class="stat-card max-sm:!p-3">
                    <div class="flex items-center justify-between mb-1 sm:mb-sm">
                        <span class="font-label-sm text-label-sm text-secondary uppercase">Emergency Leave (EL)</span>
                        <div class="max-sm:hidden w-8 h-8 rounded-xl bg-secondary-container flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-secondary text-[18px]" style="font-variation-settings:'FILL' 1;">emergency</span>
                        </div>
                    </div>
                    <div class="flex items-baseline gap-xs">
                        <span class="font-display-lg text-display-lg max-sm:!text-[1.5rem] max-sm:!leading-8 text-on-surface">{{ $days(max(0, $elTotal - $elUsed)) }}</span>
                        <span class="font-body-md text-body-md text-secondary">/ {{ $days($elTotal) }} days</span>
                    </div>
                    <p class="hidden sm:flex font-label-sm text-label-sm text-secondary mt-sm items-center gap-[4px]">
                        <span class="material-symbols-outlined text-[16px]">bolt</span>
                        Instant approval. No notice required.
                    </p>
                </div>

                <!-- Hajj Leave -->
                <div class="stat-card max-sm:!p-3 {{ $isHlEligible ? '' : 'opacity-60 bg-surface-container' }}">
                    <div class="flex items-center justify-between mb-1 sm:mb-sm">
                        <span class="font-label-sm text-label-sm text-secondary uppercase">Hajj Leave (HL)</span>
                        <div class="max-sm:hidden w-8 h-8 rounded-xl {{ $isHlEligible ? 'bg-tertiary-fixed' : 'bg-surface-variant' }} flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined {{ $isHlEligible ? 'text-tertiary' : 'text-secondary' }} text-[18px]" style="font-variation-settings:'FILL' 1;">mosque</span>
                        </div>
                    </div>
                    <div class="flex items-baseline gap-xs">
                        <span class="font-display-lg text-display-lg max-sm:!text-[1.5rem] max-sm:!leading-8 text-on-surface">{{ $days(max(0, $hlTotal - $hlUsed)) }}</span>
                        <span class="font-body-md text-body-md text-secondary">/ {{ $days($hlTotal) }} days</span>
                    </div>
                    <p class="hidden sm:flex font-label-sm text-label-sm {{ $isHlEligible ? 'text-tertiary' : 'text-secondary' }} mt-sm items-center gap-[4px]">
                        <span class="material-symbols-outlined text-[16px]">{{ $isHlEligible ? 'verified' : 'block' }}</span>
                        {{ $isHlEligible ? 'Eligible — 3-yr tenure met' : 'Not Eligible (requires 3 yrs)' }}
                    </p>
                </div>

            </div>
        </section>

        <!-- Notice Rule Banner -->
        <div class="sm:hidden mb-md flex items-center gap-2 bg-secondary-container border border-outline-variant rounded-lg px-3 py-2 text-xs text-on-surface">
            <span class="material-symbols-outlined text-secondary text-[16px] shrink-0" style="font-variation-settings:'FILL' 1;">info</span>
            <span><strong>3 business days' notice</strong> needed, except MC &amp; Emergency Leave.</span>
        </div>
        <div class="hidden sm:flex mb-xl items-start gap-sm bg-secondary-container border border-outline-variant rounded-xl px-md py-sm">
            <span class="material-symbols-outlined text-secondary text-[20px] shrink-0 mt-[2px]" style="font-variation-settings:'FILL' 1;">info</span>
            <div class="font-body-md text-body-md text-on-surface">
                <strong>Notice Period:</strong> All leave types (except MC and Emergency Leave) require a minimum of <strong>3 business days' notice</strong>. Weekend and public holiday days are automatically excluded from your leave count.
            </div>
        </div>

        <!-- Apply For Leave Form -->
        <section class="widget-card mb-xl" aria-labelledby="applyHeading">
            <div class="widget-header">
                <div>
                    <h2 id="applyHeading" class="font-headline-md text-headline-md text-on-surface">Apply for Leave</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">Working days (excl. weekends &amp; public holidays) will be deducted.</p>
                </div>
                <span class="role-badge staff">Self-Service</span>
            </div>

            <div class="widget-body">
                <form action="{{ route('leave.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-lg" id="leaveApplicationForm">
                    @csrf

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-md">
                        <!-- Leave Type -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="leaveTypeSelect">Leave Type <span class="text-primary">*</span></label>
                            <div class="relative">
                                <select class="glosev-input w-full appearance-none" id="leaveTypeSelect" name="leaveType" required>
                                    <option disabled selected value="">Select Leave Category</option>
                                    <option value="AL">Annual Leave (AL)</option>
                                    <option value="MC">Medical Leave (MC)</option>
                                    <option value="EL">Emergency Leave (EL)</option>
                                    <option value="HL">Hajj Leave (HL)</option>
                                    <option value="UL">Unpaid Leave (UL)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Start Date -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="startDate">Start Date <span class="text-primary">*</span></label>
                            <input class="glosev-input cursor-pointer appearance-none" id="startDate" name="startDate" required type="date"
                                   min="{{ $minDateAl }}" />
                            <p class="font-body-sm text-body-sm text-secondary mt-[2px]" id="startDateHint">Min. 3 days notice required.</p>
                        </div>

                        <!-- End Date -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="endDate">End Date <span class="text-primary">*</span></label>
                            <input class="glosev-input cursor-pointer appearance-none" id="endDate" name="endDate" required type="date"
                                   min="{{ $minDateAl }}" />
                            <p class="font-body-sm text-body-sm text-secondary mt-[2px]">Expected return on following work day.</p>
                        </div>
                    </div>

                    <!-- Working Days Preview -->
                    <div id="workingDaysPreview" class="hidden">
                        <div class="flex items-center gap-sm bg-primary-fixed border border-outline-variant rounded-xl px-md py-sm">
                            <span class="material-symbols-outlined text-primary text-[22px]" style="font-variation-settings:'FILL' 1;">date_range</span>
                            <div>
                                <p class="font-label-sm text-label-sm text-secondary uppercase">Chargeable Working Days</p>
                                <p class="font-headline-md text-headline-md text-primary font-bold" id="workingDaysCount">—</p>
                            </div>
                            <div class="ml-auto text-right">
                                <p class="font-label-sm text-label-sm text-secondary">Calendar days</p>
                                <p class="font-body-md text-body-md text-on-surface font-semibold" id="calendarDaysCount">—</p>
                            </div>
                        </div>
                        <div id="holidayInfo" class="hidden mt-sm">
                            <p class="font-body-sm text-body-sm text-secondary flex items-center gap-xs">
                                <span class="material-symbols-outlined text-[14px]">celebration</span>
                                <span id="holidayInfoText"></span>
                            </p>
                        </div>
                    </div>

                    <!-- Reason -->
                    <div class="flex flex-col gap-xs">
                        <label class="glosev-label" for="leaveReason">Remarks / Reason <span class="text-primary">*</span></label>
                        <textarea class="glosev-input resize-none appearance-none" id="leaveReason" name="remarks"
                                  placeholder="Provide details or reasons for taking leave..." required rows="3"></textarea>
                    </div>

                    <!-- Optional Initial MC Slip Attachment (visible when Medical Leave is selected) -->
                    <div id="initialMcUploadContainer" class="hidden flex flex-col gap-xs p-md bg-surface-container-low border border-outline-variant rounded-xl">
                        <label class="glosev-label font-bold text-xs" for="initialMcSlipFile">
                            Medical Certificate (MC Slip) 
                            <span class="text-xs text-secondary font-normal">(Attach now to notify approver immediately, or upload within 48 hours)</span>
                        </label>
                        <input type="file" name="mcSlipFile" id="initialMcSlipFile" accept=".pdf,.png,.jpg,.jpeg" 
                               class="text-xs text-gray-500 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-primary hover:file:bg-blue-100" />
                        <p class="text-[11px] text-secondary">If not attached, your supervisor will not be notified until uploaded. You have 48 hours before auto-conversion to Annual Leave (or Unpaid Leave if your Annual Leave is used up).</p>
                    </div>

                    <div class="flex items-center justify-end gap-sm pt-sm border-t border-outline-variant">
                        <button class="btn-secondary appearance-none" type="reset">Clear Form</button>
                        <button class="btn-primary appearance-none" type="submit" id="leaveSubmitBtn">
                            <span class="material-symbols-outlined text-[18px]">send</span>
                            Submit Request
                        </button>
                    </div>
                </form>
            </div>
        </section>

        <!-- Leave History -->
        <section class="widget-card" aria-labelledby="historyHeading">
            <div class="widget-header flex flex-col sm:flex-row sm:items-center sm:justify-between gap-sm">
                <div>
                    <h2 id="historyHeading" class="font-headline-md text-headline-md text-on-surface">Leave History</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">Overview of submitted leave applications and current stages.</p>
                </div>
                <div class="flex items-center gap-xs m-toolbar">
                    <button type="button" class="text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 font-semibold py-1 px-3 rounded inline-flex items-center" onclick="exportPersonalPdf('Leave')">Export to PDF</button>
                    <span class="font-body-sm text-body-sm text-secondary ml-1">Filter:</span>
                    <select id="statusFilter" class="appearance-none pr-8 text-body-sm font-body-sm bg-surface-container-lowest border border-outline-variant rounded-lg px-sm py-[6px] text-on-surface focus:outline-none focus:ring-1 focus:ring-primary">
                        <option value="all">All Requests</option>
                        <option value="pending">Pending</option>
                        <option value="incomplete">Incomplete (MC)</option>
                        <option value="approved">Approved</option>
                        <option value="completed">Completed</option>
                        <option value="rejected">Rejected</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="personalHistoryTable" class="w-full text-left border-collapse m-cards">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Leave Type</th>
                            <th class="py-[14px] px-lg">Date Range</th>
                            <th class="py-[14px] px-lg text-center">Working Days</th>
                            <th class="py-[14px] px-lg">Remarks</th>
                            <th class="py-[14px] px-lg text-center">Status</th>
                            <th class="py-[14px] px-lg text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @if ($history->isEmpty())
                        <tr>
                            <td colspan="6" class="py-xl text-center text-secondary">No leave history found.</td>
                        </tr>
                        @else
                        @foreach ($history as $r)
                        @php($st = (string) $r->status)
                        <tr class="leave-row hover:bg-surface-container-lowest transition-colors"
                            data-status="{{ $st !== '' ? strtolower($st) : 'pending' }}">
                            <td class="py-md px-lg font-semibold">
                                <div class="flex items-center gap-[10px]">
                                    <span class="w-2.5 h-2.5 rounded-full bg-primary"></span>
                                    {{ $r->typeLabel() }}
                                </div>
                            </td>
                            <td class="py-md px-lg text-secondary whitespace-nowrap">
                                {{ $r->start_date?->format('Y-m-d') }} &ndash; {{ $r->end_date?->format('Y-m-d') }}
                            </td>
                            <td class="py-md px-lg text-center font-semibold">
                                {{ $r->days() }}
                            </td>
                            <td class="py-md px-lg text-secondary max-w-xs truncate" title="{{ $r->remarks }}">
                                {{ $r->remarks ?? '—' }}
                            </td>
                            <td class="py-md px-lg text-center">
                                
                                    @if ($st === 'INCOMPLETE')
                                        <button type="button" 
                                                class="bg-red-600 text-white px-4 py-1.5 rounded-md font-bold text-sm shadow hover:bg-red-700 transition"
                                                data-id="{{ $r->id }}" 
                                                data-type="{{ $r->leave_type ?? 'MC' }}" 
                                                data-created="{{ $r->created_at?->format('Y-m-d H:i:s') }}" 
                                                data-approved="{{ $r->created_at?->format('Y-m-d H:i:s') }}"
                                                onclick="openUploadModal(this)">
                                            Action Required
                                        </button>
                                    
                                    @elseif ($st === 'APPROVED')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Approved
                                        </span>
                                    
                                    @elseif ($st === 'REJECTED')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-red-50 text-red-700 border-red-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                            Rejected
                                        </span>
                                    
                                    @elseif ($st === 'PENDING_VERIFICATION')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-blue-50 text-blue-700 border-blue-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                            Pending Verification
                                        </span>
                                    
                                    @elseif ($st === 'PENDING_CANCELLATION')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-orange-50 text-orange-700 border-orange-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                                            Cancellation Requested
                                        </span>
                                    
                                    @elseif ($st === 'AUTO_CONVERTED')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-purple-50 text-purple-700 border-purple-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                                            Auto Converted
                                        </span>
                                    
                                    @elseif ($st === 'COMPLETED')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-gray-500"></span>
                                            Completed
                                        </span>
                                    
                                    @elseif ($st === 'CANCELLED') {{-- new, 29 Dec 2026 (B6): cancellation approved by the Superadmin --}}
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-slate-100 text-slate-600 border-slate-300">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                            Cancelled
                                        </span>
                                    
                                    @elseif ($st === 'EXPIRED')
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-slate-100 text-slate-600 border-slate-300">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                            Expired
                                        </span>
                                    
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-700 border-amber-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                            Pending
                                        </span>
                                    
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right">
                                {{-- Fixed slots: Details | Edit / Upload MC | Cancel, empty when they do not apply (see action-slots.css) --}}
                                <div class="act-cell">
                                    <span class="act-slot act-w-details">
                                            <button type="button"
                                                    class="px-3 py-1 rounded-md text-sm font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 flex items-center gap-1.5 transition-colors"
                                                    data-id="{{ $r->id }}"
                                                    data-type="{{ $r->leave_type }}"
                                                    data-type-label="{{ $r->typeLabel() }}"
                                                    data-start="{{ $r->start_date?->format('Y-m-d') }}"
                                                    data-end="{{ $r->end_date?->format('Y-m-d') }}"
                                                    data-days="{{ $r->days() }}"
                                                    data-status="{{ $st }}"
                                                    data-remarks="{{ $r->remarks }}"
                                                    data-mc="{{ $r->mc_slip_url }}"
                                                    data-amended-at="{{ $r->last_amended_at?->format('Y-m-d H:i') }}"
                                                    data-amended-reason="{{ $r->amendment_reason }}"
                                                    onclick="openLeaveDetailsModal(this)">
                                                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                </svg>
                                                Details
                                            </button>
                                    </span>
                                    <span class="act-slot act-w-edit">
                                        @if ($st === 'PENDING')
                                        <button type="button"
                                                class="px-3 py-1 rounded-md text-sm font-medium text-amber-700 bg-white border border-amber-200 hover:bg-amber-50 flex items-center gap-1.5 transition-colors"
                                                data-id="{{ $r->id }}"
                                                data-type="{{ $r->leave_type }}"
                                                data-start="{{ $r->start_date?->format('Y-m-d') }}"
                                                data-end="{{ $r->end_date?->format('Y-m-d') }}"
                                                data-remarks="{{ $r->remarks }}"
                                                onclick="openEditLeaveModal(this)">
                                            <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            Edit
                                        </button>
                                        @elseif ($st === 'INCOMPLETE')
                                        <button type="button" 
                                                class="px-3 py-1 rounded-md text-sm font-medium text-blue-700 bg-white border border-blue-200 hover:bg-blue-50 flex items-center gap-1.5 transition-colors"
                                                data-id="{{ $r->id }}" 
                                                data-type="{{ $r->leave_type ?? 'MC' }}" 
                                                data-created="{{ $r->created_at?->format('Y-m-d H:i:s') }}" 
                                                data-approved="{{ $r->created_at?->format('Y-m-d H:i:s') }}"
                                                onclick="openUploadModal(this)">
                                            <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                            </svg>
                                            Upload MC
                                        </button>
                                        @endif
                                    </span>
                                    <span class="act-slot act-w-cancel">
                                        @if ($st === 'PENDING')
                                        <form action="{{ route('leave.cancel') }}" method="POST" class="inline-flex m-0 p-0">
                                            @csrf
                                            <input type="hidden" name="leaveId" value="{{ $r->id }}" />
                                            <button type="submit" 
                                                    class="px-3 py-1 rounded-md text-sm font-medium text-red-700 bg-white border border-red-200 hover:bg-red-50 flex items-center gap-1.5 transition-colors"
                                                    onclick="return confirm('Cancel this leave request? Your balance will be restored.');">
                                                <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                                Cancel
                                            </button>
                                        </form>
                                        @elseif ($st === 'APPROVED' && $r->isFuture())
                                        <form action="{{ route('leave.requestCancellation') }}" method="POST" class="inline-flex m-0 p-0">
                                            @csrf
                                            <input type="hidden" name="leaveId" value="{{ $r->id }}" />
                                            <button type="submit" 
                                                    class="px-3 py-1 rounded-md text-sm font-medium text-red-700 bg-white border border-red-200 hover:bg-red-50 flex items-center gap-1.5 transition-colors"
                                                    onclick="return confirm('Request cancellation of this approved leave? An administrator will review.');">
                                                <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                                Cancel
                                            </button>
                                        </form>
                                        @endif
                                    </span>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                        @endif
                    </tbody>
                </table>
            </div>

            @if ($history->isNotEmpty())
            <div class="px-lg py-sm bg-surface-container-low border-t border-outline-variant flex items-center justify-between font-body-sm text-body-sm text-secondary">
                <span>Showing page {{ $currentPage }} of {{ $totalPages }}</span>
                <div class="flex items-center gap-[4px]">
                    @if ($currentPage > 1)
                    <a href="{{ route('leave.index', ['page' => $currentPage - 1]) }}"
                       class="appearance-none px-[10px] py-[4px] rounded border border-outline-variant bg-surface-container-lowest hover:bg-surface-container">Previous</a>
                    @endif
                    <span class="px-[10px] py-[4px] rounded border border-primary bg-primary text-on-primary font-medium">{{ $currentPage }}</span>
                    @if ($currentPage < $totalPages)
                    <a href="{{ route('leave.index', ['page' => $currentPage + 1]) }}"
                       class="appearance-none px-[10px] py-[4px] rounded border border-outline-variant bg-surface-container-lowest hover:bg-surface-container">Next</a>
                    @endif
                </div>
            </div>
            @endif
        </section>

@endsection

@push('scripts')
<!-- ========== TOAST ========== -->
@if ($toast !== null)
<div id="dashToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border text-body-md font-semibold
            max-w-sm w-[calc(100%-2rem)] {{ $errorMsg !== null ? 'bg-error-container border-outline-variant text-on-error-container' : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed' }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $errorMsg !== null ? 'error' : 'check_circle' }}</span>
    <span class="flex-1">{{ $toast }}</span>
    <button onclick="document.getElementById('dashToast').classList.add('toast-hidden')"
            aria-label="Dismiss"
            class="appearance-none ml-auto hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif

<!-- ========== Stage 2 Document Upload Modal ========== -->
<div id="uploadDocumentModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeUploadModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-md bg-surface-container-lowest rounded-2xl shadow-2xl p-xl flex flex-col gap-lg border border-outline-variant">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-sm">
                <span class="material-symbols-outlined text-red-600 text-[26px]">upload_file</span>
                <h3 id="uploadModalTitle" class="font-headline-md text-headline-md text-on-surface font-bold">Upload MC Slip</h3>
            </div>
            <button type="button" onclick="closeUploadModal()" class="appearance-none p-xs rounded hover:bg-surface-container-low transition-colors text-secondary hover:text-on-surface">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <!-- Prominent Warning Banner with Countdown Timer -->
        <div class="p-md bg-red-50 border border-red-200 rounded-xl text-body-sm text-red-800 flex items-start gap-sm">
            <span class="material-symbols-outlined text-red-600 text-[22px] shrink-0 mt-0.5">timer</span>
            <div class="flex-1">
                <p class="font-bold text-red-900" id="uploadModalSubtitle">Action Required: Document Upload</p>
                <p class="text-xs text-red-700 mt-0.5">
                    Time Remaining: <span id="countdownTimer" class="font-bold text-red-600">Calculating...</span>
                </p>
            </div>
        </div>

        <form id="uploadDocForm" action="{{ route('documents.upload') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-md">
            @csrf
            <input type="hidden" name="id" id="uploadModalRecordId" value="" />
            <input type="hidden" name="type" id="uploadModalRecordType" value="MC" />

            <div class="upload-zone group cursor-pointer border-2 border-dashed border-outline-variant hover:border-primary rounded-xl p-lg text-center transition" onclick="document.getElementById('uploadDocFileInput').click()">
                <input accept=".pdf,.png,.jpg,.jpeg" class="hidden" id="uploadDocFileInput" name="documentFile" type="file" onchange="showUploadedDocName(this)" required />
                <span class="material-symbols-outlined text-secondary text-[36px] mb-xs block">cloud_upload</span>
                <p class="font-semibold text-on-surface">
                    <span class="text-primary hover:underline">Click to upload</span> or drag &amp; drop
                </p>
                <p class="font-body-md text-body-md text-secondary mt-xs" id="uploadDocFileNameDisplay">PDF, PNG, JPG (max 10 MB)</p>
            </div>

            <div class="flex items-center justify-end gap-sm pt-sm border-t border-outline-variant">
                <button type="button" class="btn-secondary appearance-none" onclick="closeUploadModal()">Cancel</button>
                <button type="submit" id="uploadModalSubmitBtn" class="btn-primary appearance-none bg-primary text-on-primary">
                    <span class="material-symbols-outlined text-[18px]">upload</span>
                    Submit Document
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========== Edit Leave Modal (Staff Self-Service for PENDING only) ========== -->
<div id="editLeaveModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeEditLeaveModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg bg-surface-container-lowest rounded-2xl shadow-2xl p-6 flex flex-col gap-4 border border-outline-variant max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-outline-variant">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-[24px]">edit_calendar</span>
                <h3 class="font-bold text-gray-900 text-base">Edit Leave Application</h3>
            </div>
            <button type="button" onclick="closeEditLeaveModal()" class="text-secondary hover:text-on-surface p-1 rounded">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <form id="editLeaveForm" action="{{ route('leave.update') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="leaveId" id="editLeaveId" value="" />

            <div class="flex flex-col gap-1">
                <label class="glosev-label font-bold text-xs" for="editLeaveType">Leave Type <span class="text-primary">*</span></label>
                <select name="leaveType" id="editLeaveType" class="glosev-input py-2 text-sm" required>
                    <option value="AL">Annual Leave (AL)</option>
                    <option value="MC">Medical Leave (MC)</option>
                    <option value="EL">Emergency Leave (EL)</option>
                    <option value="UL">Unpaid Leave (UL)</option>
                    <option value="HL">Hajj Leave (HL)</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label class="glosev-label font-bold text-xs" for="editStartDate">Start Date <span class="text-primary">*</span></label>
                    <input type="date" name="startDate" id="editStartDate" class="glosev-input py-2 text-sm" required />
                </div>
                <div class="flex flex-col gap-1">
                    <label class="glosev-label font-bold text-xs" for="editEndDate">End Date <span class="text-primary">*</span></label>
                    <input type="date" name="endDate" id="editEndDate" class="glosev-input py-2 text-sm" required />
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label font-bold text-xs" for="editRemarks">Reason / Remarks <span class="text-primary">*</span></label>
                <textarea name="remarks" id="editRemarks" rows="3" class="glosev-input resize-none text-sm" required placeholder="Please provide the reason for your leave..."></textarea>
            </div>

            <div id="editMcSlipSection" class="flex flex-col gap-1">
                <label class="glosev-label font-bold text-xs" for="editMcSlipFile">Medical Slip (Optional Replacement)</label>
                <input type="file" name="mcSlipFile" id="editMcSlipFile" accept=".pdf,.png,.jpg,.jpeg" class="text-xs text-gray-500 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-primary hover:file:bg-blue-100" />
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-outline-variant">
                <button type="button" onclick="closeEditLeaveModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-semibold">Cancel</button>
                <button type="submit" class="px-4 py-2 bg-primary hover:bg-primary-hover text-white rounded-lg text-xs font-bold flex items-center gap-1 shadow-sm">
                    <span class="material-symbols-outlined text-[16px]">save</span> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script src="{{ asset('assets/js/details-modal.js') }}"></script>

<script>
'use strict';

// ── Toast auto-dismiss ──────────────────────────────────────────────────────
(function () {
    var toast = document.getElementById('dashToast');
    if (toast) { setTimeout(function () { toast.classList.add('toast-hidden'); }, 6000); }
})();

// ── Sidebar toggle ──────────────────────────────────────────────────────────
// ── Leave type / date range logic ───────────────────────────────────────────
var MIN_DATE_AL   = {{ \Illuminate\Support\Js::from($minDateAl) }};
var MIN_DATE_MCEL = {{ \Illuminate\Support\Js::from($minDateMcEl) }};
var IS_HL_ELIGIBLE = {{ $isHlEligible ? 'true' : 'false' }};
var TODAY = {{ \Illuminate\Support\Js::from($minDateMcEl) }};

var leaveTypeSelect = document.getElementById('leaveTypeSelect');
var startDateInput  = document.getElementById('startDate');
var endDateInput    = document.getElementById('endDate');
var startDateHint   = document.getElementById('startDateHint');

leaveTypeSelect.addEventListener('change', function () {
    var lt = this.value;

    // HL eligibility check
    if (lt === 'HL' && !IS_HL_ELIGIBLE) {
        alert('You are not entitled to apply for Hajj Leave. A minimum of 3 years of service is required.');
        this.value = '';
        return;
    }

    // Adjust min date based on leave type
    if (lt === 'MC' || lt === 'EL') {
        startDateInput.min = MIN_DATE_MCEL;
        endDateInput.min   = MIN_DATE_MCEL;
        if (startDateHint) {
            startDateHint.textContent = lt === 'MC'
                ? 'Medical Leave: no advance notice required.'
                : 'Emergency Leave: can start today. Auto-approved up to your EL balance; extra days become Unpaid Leave.';
        }
    } else {
        startDateInput.min = MIN_DATE_AL;
        endDateInput.min   = MIN_DATE_AL;
        if (startDateHint) {
            startDateHint.textContent = 'Minimum 3 days notice required.';
        }
    }

    var mcContainer = document.getElementById('initialMcUploadContainer');
    if (mcContainer) {
        if (lt === 'MC') {
            mcContainer.classList.remove('hidden');
        } else {
            mcContainer.classList.add('hidden');
        }
    }

    updateWorkingDaysPreview();
});

startDateInput.addEventListener('change', function () {
    // Keep end date >= start date
    if (endDateInput.value && endDateInput.value < this.value) {
        endDateInput.value = this.value;
    }
    endDateInput.min = this.value;
    updateWorkingDaysPreview();
});

endDateInput.addEventListener('change', updateWorkingDaysPreview);

var currentWorkingDaysCount = -1;

function updateWorkingDaysPreview() {
    var start = startDateInput.value;
    var end   = endDateInput.value;
    var preview = document.getElementById('workingDaysPreview');
    var submitBtn = document.getElementById('leaveSubmitBtn');

    if (!start || !end || end < start) {
        preview.classList.add('hidden');
        currentWorkingDaysCount = -1;
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
        }
        return;
    }

    var startD = new Date(start + 'T00:00:00');
    var endD   = new Date(end + 'T00:00:00');
    var calDays = Math.round((endD - startD) / 86400000) + 1;

    // Show initial preview state while querying live Google Calendar API
    preview.classList.remove('hidden');
    document.getElementById('calendarDaysCount').textContent = calDays + ' calendar days';
    document.getElementById('workingDaysCount').innerHTML =
        '<span class="text-sm font-semibold text-primary animate-pulse">Calculating...</span>';

    // Live Google Calendar API calculation via backend endpoint
    var ajaxUrl = {{ \Illuminate\Support\Js::from(route('leave.workingDays')) }} + '?startDate=' +
                  encodeURIComponent(start) + '&endDate=' + encodeURIComponent(end);

    fetch(ajaxUrl)
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data && data.success) {
                applyCalculationResults(data.workingDays, data.calendarDays, data.weekendsCount, data.holidays);
            } else {
                console.warn('API calculation returned error:', data ? data.error : 'Unknown');
            }
        })
        .catch(function (err) {
            console.error('Error fetching live Google Calendar holiday calculation:', err);
        });
}

function applyCalculationResults(workDays, calDays, weekendDeducted, holidayList) {
    currentWorkingDaysCount = workDays;
    var preview = document.getElementById('workingDaysPreview');
    var holidayInfo = document.getElementById('holidayInfo');
    var holidayText = document.getElementById('holidayInfoText');
    var submitBtn = document.getElementById('leaveSubmitBtn');

    document.getElementById('workingDaysCount').textContent =
        workDays + ' day' + (workDays === 1 ? '' : 's');
    document.getElementById('calendarDaysCount').textContent = calDays + ' calendar days';

    if (workDays <= 0) {
        holidayInfo.classList.remove('hidden');
        holidayText.innerHTML = '<span class="text-error font-bold flex items-center gap-1">' +
            '<span class="material-symbols-outlined text-[16px]">warning</span>' +
            'Selected dates fall entirely on non-working days / public holidays.</span>';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
        }
    } else {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
        }

        var deductionDetails = [];
        if (holidayList && holidayList.length > 0) {
            var holidayNames = holidayList.map(function (h) { return String(h.name).replace(/&/g, '&amp;').replace(/</g, '&lt;'); }).join(', ');
            deductionDetails.push(holidayList.length + ' public holiday (' + holidayNames + ')');
        }
        if (weekendDeducted > 0) {
            deductionDetails.push(weekendDeducted + ' weekend day(s)');
        }

        holidayInfo.classList.remove('hidden');
        if (deductionDetails.length > 0) {
            holidayText.innerHTML = deductionDetails.join(' & ') + ' excluded.<br/>' +
                '<span class="font-bold text-primary">Total leave days deducted: ' + workDays + ' day(s)</span>';
        } else {
            holidayText.innerHTML = '<span class="font-bold text-primary">Total leave days deducted: ' + workDays + ' day(s)</span>';
        }
    }

    preview.classList.remove('hidden');
}

// Prevent form submission if dates fall entirely on weekends or public holidays
var leaveForm = document.getElementById('leaveApplicationForm');
if (leaveForm) {
    leaveForm.addEventListener('submit', function (e) {
        if (currentWorkingDaysCount === 0) {
            e.preventDefault();
            alert('Selected dates fall entirely on non-working days / public holidays.');
        }
    });
}

// ── Status filter ───────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    var filter = document.getElementById('statusFilter');
    if (filter) {
        filter.addEventListener('change', function () {
            var val = this.value.toLowerCase().replace(/_/g,'');
            var rows = document.querySelectorAll('.leave-row');
            rows.forEach(function (row) {
                if (val === 'all') {
                    row.style.display = '';
                } else {
                    var rowStatus = (row.getAttribute('data-status') || '').replace(/_/g,'');
                    row.style.display = rowStatus.indexOf(val) !== -1 ? '' : 'none';
                }
            });
        });
    }
});

// ── Emergency Leave over the balance: confirm before sending ────────────────
function confirmElSplit(form, typeId, startId, endId) {
    if (!form) return;
    // capture phase, so this runs before the other submit handlers
    form.addEventListener('submit', function (e) {
        var start = document.getElementById(startId).value;
        var end = document.getElementById(endId).value;
        if (document.getElementById(typeId).value !== 'EL' || !start || !end) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (form.dataset.checking) return; // a second click while the balance is being checked
        form.dataset.checking = '1';
        fetch(@json(route('leave.elPreview')) + '?startDate=' + encodeURIComponent(start) + '&endDate=' + encodeURIComponent(end))
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success && data.confirm && !window.confirm(data.message + ' Continue?')) {
                    delete form.dataset.checking;
                    return;
                }
                var field = form.querySelector('input[name="confirmedUlDays"]');
                if (!field) {
                    field = document.createElement('input');
                    field.type = 'hidden';
                    field.name = 'confirmedUlDays';
                    form.appendChild(field);
                }
                field.value = data.success ? data.token : '';
                form.submit();
            })
            .catch(function () { form.submit(); }); // the server refuses an unconfirmed split
    }, true);
}
confirmElSplit(document.getElementById('leaveApplicationForm'), 'leaveTypeSelect', 'startDate', 'endDate');
confirmElSplit(document.getElementById('editLeaveForm'), 'editLeaveType', 'editStartDate', 'editEndDate');

// ── Submit guard ────────────────────────────────────────────────────────────
document.getElementById('leaveApplicationForm').addEventListener('submit', function () {
    var btn = document.getElementById('leaveSubmitBtn');
    if (btn && !btn.disabled) {
        btn.disabled = true;
        btn.classList.add('opacity-60', 'cursor-not-allowed');
        btn.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span>&nbsp;Submitting&hellip;';
    }
});

// ── Stage 2 Upload Modal & Countdown Logic ─────────────────────────────────
var uploadCountdownInterval = null;

function parseTimestamp(tsStr) {
    if (!tsStr) return null;
    var cleanStr = tsStr.trim().replace(' ', 'T');
    var d = new Date(cleanStr);
    if (!isNaN(d.getTime())) return d;
    var m = tsStr.match(/(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/);
    if (m) {
        return new Date(m[1], m[2] - 1, m[3], m[4], m[5], m[6]);
    }
    return null;
}

function openUploadModal(btnOrEl) {
    var id, type, createdStr, approvedStr;
    if (btnOrEl && btnOrEl.getAttribute) {
        id = btnOrEl.getAttribute('data-id');
        type = btnOrEl.getAttribute('data-type') || 'MC';
        createdStr = btnOrEl.getAttribute('data-created');
        approvedStr = btnOrEl.getAttribute('data-approved');
    } else {
        id = btnOrEl;
        type = 'MC';
    }

    document.getElementById('uploadModalRecordId').value = id || '';
    document.getElementById('uploadModalRecordType').value = type || 'MC';

    // Reset file input
    var fileInput = document.getElementById('uploadDocFileInput');
    if (fileInput) fileInput.value = '';
    var display = document.getElementById('uploadDocFileNameDisplay');
    if (display) {
        display.textContent = 'PDF, PNG, JPG (max 10 MB)';
        display.classList.remove('text-primary', 'font-semibold');
    }

    var isMC = (!type || type === 'MC' || type === 'MEDICAL' || type.indexOf('MC') === 0);
    var titleEl = document.getElementById('uploadModalTitle');
    var subEl = document.getElementById('uploadModalSubtitle');
    if (isMC) {
        titleEl.textContent = 'Upload MC Slip';
        if (subEl) subEl.textContent = 'Medical certificate must be submitted within 48 hours.';
    } else {
        titleEl.textContent = 'Upload Receipt';
        if (subEl) subEl.textContent = 'Cash advance receipt must be submitted within 72 hours of approval.';
    }

    var submitBtn = document.getElementById('uploadModalSubmitBtn');
    var timerSpan = document.getElementById('countdownTimer');

    var allowedHours = isMC ? 48 : 72;
    var baseTimeStr = isMC ? createdStr : (approvedStr || createdStr);
    var baseDate = parseTimestamp(baseTimeStr);

    if (uploadCountdownInterval) {
        clearInterval(uploadCountdownInterval);
    }

    function updateCountdown() {
        if (!baseDate) {
            timerSpan.textContent = allowedHours + " hours remaining";
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            return;
        }

        var now = new Date().getTime();
        var elapsed = now - baseDate.getTime();
        var totalAllowedMs = allowedHours * 60 * 60 * 1000;
        var remainingMs = totalAllowedMs - elapsed;

        if (remainingMs <= 0) {
            timerSpan.textContent = "EXPIRED - Please contact Admin";
            timerSpan.classList.add('font-extrabold', 'text-red-700');
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            if (uploadCountdownInterval) {
                clearInterval(uploadCountdownInterval);
            }
        } else {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            var totalSecs = Math.floor(remainingMs / 1000);
            var h = Math.floor(totalSecs / 3600);
            var m = Math.floor((totalSecs % 3600) / 60);
            var s = totalSecs % 60;
            timerSpan.textContent = h + "h " + (m < 10 ? "0" + m : m) + "m " + (s < 10 ? "0" + s : s) + "s";
        }
    }

    updateCountdown();
    uploadCountdownInterval = setInterval(updateCountdown, 1000);

    document.getElementById('uploadDocumentModal').classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeUploadModal() {
    if (uploadCountdownInterval) {
        clearInterval(uploadCountdownInterval);
    }
    document.getElementById('uploadDocumentModal').classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function showUploadedDocName(input) {
    var display = document.getElementById('uploadDocFileNameDisplay');
    if (input.files && input.files[0]) {
        display.textContent = 'Selected: ' + input.files[0].name;
        display.classList.add('text-primary', 'font-semibold');
    }
}

// Backwards compatibility aliases
function openMcUploadModal(leaveId) {
    openUploadModal({
        getAttribute: function(attr) {
            if (attr === 'data-id') return leaveId;
            if (attr === 'data-type') return 'MC';
            return null;
        }
    });
}
function closeMcUploadModal() {
    closeUploadModal();
}

// ── Edit Leave Modal Handlers (Staff Self-Service) ──────────────────────────
function openEditLeaveModal(btn) {
    var id = btn.getAttribute('data-id');
    var type = btn.getAttribute('data-type');
    var start = btn.getAttribute('data-start');
    var end = btn.getAttribute('data-end');
    var remarks = btn.getAttribute('data-remarks');

    document.getElementById('editLeaveId').value = id || '';
    if (type) document.getElementById('editLeaveType').value = type;
    document.getElementById('editStartDate').value = start || '';
    document.getElementById('editEndDate').value = end || '';
    document.getElementById('editRemarks').value = remarks || '';

    // Show/hide MC slip section based on leave type
    var mcSec = document.getElementById('editMcSlipSection');
    if (mcSec) {
        mcSec.style.display = (type === 'MC') ? 'flex' : 'none';
    }

    document.getElementById('editLeaveModal').classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeEditLeaveModal() {
    document.getElementById('editLeaveModal').classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

// ── Leave Details (shared View Details modal, same look as the Approval page) ──
function openLeaveDetailsModal(btn) {
    var status = btn.getAttribute('data-status') || 'PENDING';
    GlosevModal.open({
        title: 'Leave Application Details',
        badge: GlosevModal.leaveStatus(status),
        body: GlosevModal.leaveBody({
            typeLabel:     btn.getAttribute('data-type-label') || btn.getAttribute('data-type'),
            start:         btn.getAttribute('data-start'),
            end:           btn.getAttribute('data-end'),
            days:          btn.getAttribute('data-days'),
            remarks:       btn.getAttribute('data-remarks'),
            slipUrl:       btn.getAttribute('data-mc'),
            amendedAt:     btn.getAttribute('data-amended-at'),
            amendedReason: btn.getAttribute('data-amended-reason'),
            uploadsBase:   {{ \Illuminate\Support\Js::from(url('uploads').'/') }}
        })
    });
}

// Close the edit dialog on escape (the View Details modal closes itself)
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeEditLeaveModal();
    }
});
</script>
@endpush
