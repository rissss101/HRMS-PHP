{{-- Replaces: hrms-java/HRMS/web/finance/payouts.jsp --}}
@extends('layouts.app')

@section('mainId', 'payoutMain')
@section('mainClass', 'flex-1 px-lg py-lg md:px-[32px] md:py-[32px] page-enter bg-gray-50 space-y-6')

@php
    $money = fn ($v) => number_format((float) $v, 2);
    $totalPendingAmount = $staffList->sum(fn ($s) => (float) $s->total_amount);
    $totalPendingClaimsCount = $staffList->sum(fn ($s) => (int) $s->claim_count);
    $totalStaffCount = $staffList->count();
@endphp

@push('head')
    <meta name="payout-urls" content="{{ json_encode(['claims' => route('payouts.staffClaims'), 'process' => route('payouts.process'), 'block' => route('payouts.block'), 'index' => route('payouts.index'), 'uploads' => url('/Upload').'/']) }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/details-modal.css') }}" />
    <style>
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .icon-filled { font-variation-settings: 'FILL' 1, 'wght' 400; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 99px; }
        ::-webkit-scrollbar-thumb:hover { background: #9ca3af; }
    </style>
@endpush

@section('content')
    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-2">
        <div>
            <h1 class="text-3xl font-bold text-gray-900 tracking-tight leading-tight mb-2">Finance Payout Module</h1>
            <p class="text-base text-gray-600">Review approved claims &amp; execute individual or bulk bank disbursements.</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 shadow-sm">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                Live Payout Processor
            </span>
        </div>
    </div>

    <!-- TOAST ALERT -->
    <div id="payoutToast" class="hidden fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium transition-all duration-300">
        <span id="payoutToastIcon" class="material-symbols-outlined text-lg shrink-0">info</span>
        <span id="payoutToastMsg" class="flex-1">Notification</span>
        <button type="button" onclick="hideToast()" class="opacity-60 hover:opacity-100"><span class="material-symbols-outlined text-base">close</span></button>
    </div>

    <!-- KPI SUMMARY METRICS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            ['Total Pending Payout', 'bg-red-50 text-primary', 'account_balance_wallet', 'RM '.$money($totalPendingAmount), 'Approved claims waiting for bank disbursement'],
            ['Pending Claims', 'bg-amber-50 text-amber-700', 'pending_actions', $totalPendingClaimsCount, 'In status AWAITING_PAYOUT'],
            ['Staff With Pending Payouts', 'bg-blue-50 text-blue-700', 'group', $totalStaffCount, 'Employees requiring disbursement'],
            ['Recent Disbursements', 'bg-emerald-50 text-emerald-700', 'receipt_long', $recentTransactions->count(), 'Settled payout transactions recorded'],
        ] as [$label, $tint, $icon, $value, $note])
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</span>
                <span class="w-8 h-8 rounded-lg {{ $tint }} flex items-center justify-center"><span class="material-symbols-outlined text-lg">{{ $icon }}</span></span>
            </div>
            <div class="mt-3"><span class="text-2xl font-black text-gray-900">{{ $value }}</span></div>
            <p class="mt-1 text-xs text-gray-500">{{ $note }}</p>
        </div>
        @endforeach
    </div>

    <!-- TABS: PENDING PAYOUTS vs RECENT TRANSACTIONS -->
    <div class="flex border-b border-gray-200 gap-6 text-sm font-semibold">
        <button type="button" id="tabPendingPayouts" onclick="switchMainTab('pending')" class="pb-3 border-b-2 border-primary text-primary flex items-center gap-2">
            <span class="material-symbols-outlined text-lg">hourglass_top</span>
            Pending Staff Payouts
            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-primary font-bold">{{ $totalStaffCount }}</span>
        </button>
        <button type="button" id="tabRecentHistory" onclick="switchMainTab('history')" class="pb-3 border-b-2 border-transparent text-gray-500 hover:text-gray-900 flex items-center gap-2">
            <span class="material-symbols-outlined text-lg">history</span>
            Recent Payout History &amp; Receipts
        </button>
        <button type="button" id="tabBlocked" onclick="switchMainTab('blocked')" class="pb-3 border-b-2 border-transparent text-gray-500 hover:text-gray-900 flex items-center gap-2">
            <span class="material-symbols-outlined text-lg">block</span>
            Blocked Payments
            @if ($blockedClaims->isNotEmpty())<span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700 font-bold">{{ $blockedClaims->count() }}</span>@endif
        </button>
    </div>

    <!-- VIEW 1: STAFF LIST -->
    <div id="view1StaffList" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-gray-900">Staff Awaiting Payout</h2>
                    <p class="text-xs text-gray-500">Select an employee below to view their individual claims and execute a payout</p>
                </div>
                <div class="w-full sm:w-72">
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-lg">search</span>
                        <input type="text" id="staffSearchInput" onkeyup="filterStaffList()" placeholder="Search staff name or department..."
                               class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary" />
                    </div>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm" id="staffTable">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="py-3.5 px-6">Employee Name</th>
                            <th class="py-3.5 px-6">Department</th>
                            <th class="py-3.5 px-6 text-center">Total Claims Pending</th>
                            <th class="py-3.5 px-6 text-right">Total Amount (RM)</th>
                            <th class="py-3.5 px-6 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100" id="staffTableBody">
                        @forelse ($staffList as $s)
                        <tr class="hover:bg-slate-50 transition-colors cursor-pointer staff-row"
                            onclick="openStaffClaims({{ (int) $s->user_id }}, {{ \Illuminate\Support\Js::from($s->full_name) }}, {{ \Illuminate\Support\Js::from($s->department_name) }}, {{ (int) $s->claim_count }}, {{ \Illuminate\Support\Js::from((string) $s->total_amount) }})"
                            data-name="{{ mb_strtolower($s->full_name) }}"
                            data-dept="{{ mb_strtolower($s->department_name) }}">
                            <td class="py-4 px-6 font-semibold text-gray-900 flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-primary/10 text-primary flex items-center justify-center font-bold text-sm">{{ mb_strtoupper(mb_substr($s->full_name, 0, 1)) }}</div>
                                <div>
                                    <div class="text-sm font-bold text-gray-900">{{ $s->full_name }}</div>
                                    <div class="text-xs text-gray-400">{{ $s->email ?? '' }}</div>
                                </div>
                            </td>
                            <td class="py-4 px-6">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-700">{{ $s->department_name }}</span>
                            </td>
                            <td class="py-4 px-6 text-center">
                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    {{ (int) $s->claim_count }} {{ (int) $s->claim_count === 1 ? 'claim' : 'claims' }}
                                </span>
                            </td>
                            <td class="py-4 px-6 text-right font-black text-gray-900">RM {{ $money($s->total_amount) }}</td>
                            <td class="py-4 px-6 text-right">
                                <button type="button" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-red-50 hover:bg-red-100 text-primary font-semibold text-xs transition-colors">
                                    <span>View Claims</span>
                                    <span class="material-symbols-outlined text-sm">chevron_right</span>
                                </button>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-gray-400">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <span class="material-symbols-outlined text-4xl text-gray-300">task_alt</span>
                                    <p class="font-semibold text-gray-700">All Approved Claims Have Been Paid Out!</p>
                                    <p class="text-xs text-gray-400">There are currently no claims in AWAITING_PAYOUT status.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- VIEW 2: CLAIM SELECTION -->
    <div id="view2ClaimSelection" class="hidden space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <button type="button" onclick="backToStaffList()" class="w-9 h-9 rounded-xl border border-gray-200 hover:bg-gray-50 flex items-center justify-center text-gray-600 transition-colors" title="Back to Staff List">
                    <span class="material-symbols-outlined text-lg">arrow_back</span>
                </button>
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-base font-bold text-gray-900" id="selectedStaffName">Employee Name</h2>
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600" id="selectedStaffDept">Department</span>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5">Select individual or multiple claims to attach to a single bank transfer receipt</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="text-right">
                    <span class="text-xs text-gray-400 block">Total Unpaid Claims</span>
                    <span class="text-base font-bold text-gray-900" id="selectedStaffSummary">0 Claims | RM 0.00</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-4 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAllClaims(this)" class="rounded border-gray-300 text-primary focus:ring-primary w-4 h-4 cursor-pointer" />
                    <label for="selectAllCheckbox" class="text-xs font-bold text-gray-700 cursor-pointer select-none">Select All Claims</label>
                </div>
                <span class="text-xs text-gray-500" id="claimListingCount">Loading claims...</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm" id="claimsTable">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="py-3 px-4 w-10 text-center"></th>
                            <th class="py-3 px-4 w-20">Claim ID</th>
                            <th class="py-3 px-4 w-28">Date</th>
                            <th class="py-3 px-4">Claim Type</th>
                            <th class="py-3 px-4">Description / Route</th>
                            <th class="py-3 px-4 text-center">Original Receipt</th>
                            <th class="py-3 px-6 text-right">Amount (RM)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100" id="claimsTableBody"></tbody>
                </table>
            </div>
        </div>

        <!-- FLOATING STICKY ACTION BAR FOR PAYOUT PROCESSING -->
        <div class="sticky bottom-4 z-20 bg-gray-900 text-white rounded-2xl p-4 shadow-xl flex flex-col sm:flex-row items-center justify-between gap-4 border border-gray-800">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-red-600/20 text-red-400 flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-2xl">receipt_long</span></div>
                <div>
                    <div class="text-xs text-gray-400 uppercase tracking-wider font-semibold">Selected For Payout</div>
                    <div class="text-sm font-bold text-white flex items-center gap-2">
                        <span id="barSelectedCount">0 Claims Selected</span>
                        <span class="text-gray-500">•</span>
                        <span class="text-lg font-black text-white" id="barSelectedTotal">RM 0.00</span>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-3 w-full sm:w-auto">
                <button type="button" onclick="clearClaimSelection()" class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-300 hover:text-white hover:bg-gray-800 transition-colors">Clear Selection</button>
                <button type="button" id="btnOpenBlockModal" onclick="openBlockModal()" disabled
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-red-400/60 text-red-300 hover:bg-red-500/10 hover:text-red-200 disabled:opacity-40 disabled:cursor-not-allowed font-bold text-sm transition-all"
                        title="Do not pay the selected claims, and tell the staff member why">
                    <span class="material-symbols-outlined text-lg">block</span>
                    <span>Block Payment</span>
                </button>
                <button type="button" id="btnOpenProcessModal" onclick="openPayoutModal()" disabled
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-6 py-2.5 rounded-xl bg-primary hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed text-white font-bold text-sm shadow-md transition-all">
                    <span class="material-symbols-outlined text-lg">check_circle</span>
                    <span>Process Payout</span>
                </button>
            </div>
        </div>
    </div>

    <!-- VIEW: RECENT PAYOUT TRANSACTIONS -->
    <div id="viewRecentHistory" class="hidden space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-gray-200">
                <h2 class="text-base font-bold text-gray-900">Recent Bank Disbursement Transactions</h2>
                <p class="text-xs text-gray-500">Audit trail of completed payouts with attached bank transfer slips and itemized claims</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="py-3.5 px-6">Transaction Ref</th>
                            <th class="py-3.5 px-6">Staff Member</th>
                            <th class="py-3.5 px-6">Department</th>
                            <th class="py-3.5 px-6 text-center">Settled Claims</th>
                            <th class="py-3.5 px-6 text-right">Total Amount (RM)</th>
                            <th class="py-3.5 px-6 text-center">Disbursement Slip</th>
                            <th class="py-3.5 px-6">Date Processed</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($recentTransactions as $pt)
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="py-4 px-6 font-mono font-bold text-xs text-gray-700">#TX-{{ $pt->id }}</td>
                            <td class="py-4 px-6 font-semibold text-gray-900">{{ $pt->staff_name }}</td>
                            <td class="py-4 px-6"><span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-600">{{ $pt->department_name }}</span></td>
                            <td class="py-4 px-6 text-center">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    {{ (int) $pt->claim_count }} {{ (int) $pt->claim_count === 1 ? 'claim' : 'claims' }}
                                </span>
                            </td>
                            <td class="py-4 px-6 text-right font-black text-gray-900">RM {{ $money($pt->total_amount) }}</td>
                            <td class="py-4 px-6 text-center">
                                @if (! empty($pt->receipt_url))
                                    <a href="{{ url('/Upload/'.$pt->receipt_url) }}" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 transition-colors">
                                        <span class="material-symbols-outlined text-sm">attachment</span>
                                        View Receipt
                                    </a>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="py-4 px-6 text-xs text-gray-500">{{ $pt->created_at ? substr((string) $pt->created_at, 0, 16) : '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="py-12 text-center text-gray-400">No payout transactions recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- VIEW: BLOCKED PAYMENTS (new, 22 Dec 2026) -->
    <div id="viewBlocked" class="hidden space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-gray-200">
                <h2 class="text-base font-bold text-gray-900">Blocked Payments</h2>
                <p class="text-xs text-gray-500">Approved claims whose payment Finance has blocked. Blocking is final: these claims will not be paid. The staff member sees the remark.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm" id="blockedTable">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="py-3.5 px-6">Claim</th>
                            <th class="py-3.5 px-6">Staff Member</th>
                            <th class="py-3.5 px-6 text-right">Amount (RM)</th>
                            <th class="py-3.5 px-6">Remark</th>
                            <th class="py-3.5 px-6">Blocked By</th>
                            <th class="py-3.5 px-6">Date Blocked</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($blockedClaims as $bc)
                        <tr class="hover:bg-slate-50 transition-colors align-top">
                            <td class="py-4 px-6">
                                <div class="font-mono font-bold text-xs text-gray-700">#{{ $bc->id }}</div>
                                <div class="text-xs text-gray-500">{{ $bc->typeLabel() }}</div>
                            </td>
                            <td class="py-4 px-6">
                                <div class="font-semibold text-gray-900">{{ $bc->employee_name }}</div>
                                <div class="text-xs text-gray-500">{{ $bc->department_name }}</div>
                            </td>
                            <td class="py-4 px-6 text-right font-black text-gray-900 whitespace-nowrap">RM {{ $money($bc->amount) }}</td>
                            <td class="py-4 px-6 text-xs text-gray-700 max-w-sm whitespace-pre-line break-words">{{ $bc->block_reason }}</td>
                            <td class="py-4 px-6 text-xs text-gray-700">{{ $bc->blocked_by_name ?? '—' }}</td>
                            <td class="py-4 px-6 text-xs text-gray-500 whitespace-nowrap">{{ $bc->blocked_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="py-12 text-center text-gray-400">No payments have been blocked.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- BLOCK PAYMENT MODAL (new, 22 Dec 2026): the remark is required -->
    <div id="blockModal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="blockModalHeading">
        <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-gray-100 flex flex-col max-h-[90vh]">
            <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between bg-slate-50">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-red-50 text-primary flex items-center justify-center"><span class="material-symbols-outlined icon-filled text-2xl">block</span></div>
                    <div>
                        <h3 class="text-base font-bold text-gray-900" id="blockModalHeading">Block Payment</h3>
                        <p class="text-xs text-gray-500">The selected claim(s) will not be paid</p>
                    </div>
                </div>
                <button type="button" onclick="closeBlockModal()" class="w-8 h-8 rounded-full hover:bg-gray-200 flex items-center justify-center text-gray-400 hover:text-gray-600 transition-colors">
                    <span class="material-symbols-outlined text-lg">close</span>
                </button>
            </div>

            <form id="blockForm" onsubmit="submitBlock(event)" class="flex-1 overflow-y-auto p-6 space-y-5" novalidate>
                @csrf
                <input type="hidden" id="blockStaffId" name="staffId" value="" />
                <input type="hidden" id="blockClaimIds" name="claimIds" value="" />

                <div class="bg-gray-50 rounded-2xl p-4 border border-gray-200 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-200 text-xs">
                        <span class="text-gray-500">Staff Member</span>
                        <span class="font-bold text-gray-900 text-sm" id="blockStaffName">Employee Name</span>
                    </div>
                    <div class="flex items-center justify-between pt-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-500" id="blockScope">0 Claims</span>
                        <span class="text-2xl font-black text-gray-900" id="blockTotalAmount">RM 0.00</span>
                    </div>
                </div>

                <div class="max-h-32 overflow-y-auto rounded-xl border border-gray-200 divide-y divide-gray-100 text-xs" id="blockClaimsList"></div>

                <div>
                    <label for="blockReason" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Remark for the staff member <span class="text-red-500">*</span></label>
                    <textarea id="blockReason" name="reason" rows="4" maxlength="{{ \App\Services\PayoutService::BLOCK_REASON_MAX }}" required
                              placeholder="Explain why the payment is blocked, e.g. the receipt does not match the amount claimed."
                              class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                              oninput="onBlockReasonInput()"></textarea>
                    <div class="mt-1 flex items-center justify-between text-[11px]">
                        <span id="blockReasonError" class="text-red-600 font-semibold hidden">A remark is required so the staff member knows why.</span>
                        <span class="text-gray-400 ml-auto"><span id="blockReasonCount">0</span> / {{ \App\Services\PayoutService::BLOCK_REASON_MAX }}</span>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-800 flex items-start gap-2">
                    <span class="material-symbols-outlined text-base shrink-0 mt-0.5 text-red-600">warning</span>
                    <span><strong>This is final.</strong> Blocked claims are marked BLOCKED and can no longer be paid. The staff member is notified in HRMS and by e-mail, with your remark.</span>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3 border-t border-gray-100">
                    <button type="button" onclick="closeBlockModal()" class="px-5 py-2.5 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="btnConfirmBlock" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-primary hover:bg-red-700 text-white text-xs font-bold shadow-md transition-all">
                        <span class="material-symbols-outlined text-sm">block</span>
                        <span>Block Payment</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- VIEW 3: PROCESSING MODAL & MANDATORY RECEIPT UPLOAD -->
    <div id="payoutModal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-gray-100 flex flex-col max-h-[90vh]">
            <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between bg-slate-50">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-red-50 text-primary flex items-center justify-center"><span class="material-symbols-outlined icon-filled text-2xl">credit_score</span></div>
                    <div>
                        <h3 class="text-base font-bold text-gray-900" id="modalHeading">Confirm Payout Disbursement</h3>
                        <p class="text-xs text-gray-500">Upload bank slip to settle the selected claim(s)</p>
                    </div>
                </div>
                <button type="button" onclick="closePayoutModal()" class="w-8 h-8 rounded-full hover:bg-gray-200 flex items-center justify-center text-gray-400 hover:text-gray-600 transition-colors">
                    <span class="material-symbols-outlined text-lg">close</span>
                </button>
            </div>

            <form id="payoutForm" onsubmit="submitPayout(event)" class="flex-1 overflow-y-auto p-6 space-y-5">
                @csrf
                <input type="hidden" id="formStaffId" name="staffId" value="" />
                <input type="hidden" id="formClaimIds" name="claimIds" value="" />
                <input type="hidden" id="formShownTotal" name="shownTotal" value="" />

                <div class="bg-gray-50 rounded-2xl p-4 border border-gray-200 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-200 text-xs">
                        <span class="text-gray-500">Beneficiary / Staff</span>
                        <span class="font-bold text-gray-900 text-sm" id="modalStaffName">Employee Name</span>
                    </div>
                    <div class="flex items-center justify-between pb-3 border-b border-gray-200 text-xs">
                        <span class="text-gray-500">Disbursement Scope</span>
                        <span class="font-semibold text-gray-700" id="modalClaimScope">0 Claims Selected</span>
                    </div>
                    <div class="flex items-center justify-between pt-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-500">Total Disbursement Amount</span>
                        <span class="text-2xl font-black text-primary" id="modalTotalAmount">RM 0.00</span>
                    </div>
                </div>

                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-gray-500 block mb-2">Settlement Items</span>
                    <div class="max-h-36 overflow-y-auto rounded-xl border border-gray-200 divide-y divide-gray-100 text-xs" id="modalClaimsList"></div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Bank Transfer Slip / Proof of Payment <span class="text-red-500">*</span></label>
                    <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-dashed border-gray-300 hover:border-primary rounded-2xl transition-colors cursor-pointer bg-slate-50 relative"
                         id="dropZone" onclick="document.getElementById('receiptFileInput').click()">
                        <div class="space-y-2 text-center">
                            <span class="material-symbols-outlined text-4xl text-gray-400">upload_file</span>
                            <div class="text-xs text-gray-600"><span class="font-bold text-primary hover:underline">Click to browse</span> or drag &amp; drop</div>
                            <p class="text-[11px] text-gray-400">PDF, PNG, JPG, or JPEG up to 25MB</p>
                            <p class="text-xs font-bold text-gray-900 mt-2 truncate max-w-xs mx-auto" id="selectedFileName"></p>
                        </div>
                        <input id="receiptFileInput" name="receipt" type="file" required accept=".pdf,image/png,image/jpeg,image/webp" class="sr-only" onchange="handleFileSelected(this)" />
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-800 flex items-start gap-2">
                    <span class="material-symbols-outlined text-base shrink-0 mt-0.5 text-blue-600">lock</span>
                    <span><strong>Atomic Transaction:</strong> Settles all selected claims simultaneously and links them to this bank slip. All records will be marked as COMPLETED.</span>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3 border-t border-gray-100">
                    <button type="button" onclick="closePayoutModal()" class="px-5 py-2.5 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="btnConfirmSubmit" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-primary hover:bg-red-700 text-white text-xs font-bold shadow-md transition-all">
                        <span class="material-symbols-outlined text-sm">payments</span>
                        <span>Confirm &amp; Complete Payout</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/details-modal.js') }}"></script>
<!-- Google Maps Platform: route preview for mileage claims in the View Details pop-up -->
<script async defer src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($mapsKey) }}&libraries=places"></script>
<script>
    const PAYOUT_URLS = JSON.parse(document.querySelector('meta[name="payout-urls"]').content);
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
    const UPLOADS_BASE = PAYOUT_URLS.uploads;
    const esc = (v) => GlosevModal.h.esc(v == null ? '' : String(v));

    let currentStaff = { id: null, name: '', dept: '', claims: [] };
    let selectedClaimIds = new Set();

    // ── Main Tabs (Pending vs History) ──────────────────────────────────
    function switchMainTab(tab) {
        const tabPending = document.getElementById('tabPendingPayouts');
        const tabHistory = document.getElementById('tabRecentHistory');
        const viewStaff = document.getElementById('view1StaffList');
        const viewClaims = document.getElementById('view2ClaimSelection');
        const viewHist = document.getElementById('viewRecentHistory');
        const tabBlocked = document.getElementById('tabBlocked');
        const viewBlocked = document.getElementById('viewBlocked');
        const on = 'pb-3 border-b-2 border-primary text-primary flex items-center gap-2';
        const off = 'pb-3 border-b-2 border-transparent text-gray-500 hover:text-gray-900 flex items-center gap-2';

        tabPending.className = tab === 'pending' ? on : off;
        tabHistory.className = tab === 'history' ? on : off;
        tabBlocked.className = tab === 'blocked' ? on : off;
        viewStaff.classList.toggle('hidden', tab !== 'pending');
        viewClaims.classList.add('hidden');
        viewHist.classList.toggle('hidden', tab !== 'history');
        viewBlocked.classList.toggle('hidden', tab !== 'blocked');
    }

    // ── View 1: Search / Filter ─────────────────────────────────────────
    function filterStaffList() {
        const term = (document.getElementById('staffSearchInput').value || '').toLowerCase().trim();
        document.querySelectorAll('.staff-row').forEach(row => {
            const name = row.getAttribute('data-name') || '';
            const dept = row.getAttribute('data-dept') || '';
            row.style.display = (!term || name.includes(term) || dept.includes(term)) ? '' : 'none';
        });
    }

    // ── Navigation between View 1 and View 2 ────────────────────────────
    function openStaffClaims(userId, userName, userDept, totalClaims, totalAmount) {
        currentStaff.id = userId;
        currentStaff.name = userName;
        currentStaff.dept = userDept;
        selectedClaimIds.clear();

        document.getElementById('selectedStaffName').textContent = userName;
        document.getElementById('selectedStaffDept').textContent = userDept;
        document.getElementById('selectedStaffSummary').textContent = totalClaims + ' Claims | RM ' + parseFloat(totalAmount).toFixed(2);

        document.getElementById('view1StaffList').classList.add('hidden');
        document.getElementById('view2ClaimSelection').classList.remove('hidden');

        loadClaimsForStaff(userId);
    }

    function backToStaffList() {
        document.getElementById('view2ClaimSelection').classList.add('hidden');
        document.getElementById('view1StaffList').classList.remove('hidden');
        selectedClaimIds.clear();
        updateActionBar();
    }

    // ── Load Claims via AJAX ────────────────────────────────────────────
    function loadClaimsForStaff(userId) {
        const tbody = document.getElementById('claimsTableBody');
        tbody.innerHTML = '<tr><td colspan="7" class="py-12 text-center text-gray-400">Loading pending claims...</td></tr>';
        document.getElementById('claimListingCount').textContent = 'Fetching records...';

        fetch(PAYOUT_URLS.claims + '?userId=' + encodeURIComponent(userId), { headers: { 'Accept': 'application/json' } })
        .then(res => res.json())
        .then(data => {
            if (!data.success) {
                showToast(data.error || 'Failed to load claims', 'error');
                return;
            }
            currentStaff.claims = data.claims || [];
            renderClaimsTable(currentStaff.claims);
        })
        .catch(err => {
            console.error(err);
            tbody.innerHTML = '<tr><td colspan="7" class="py-12 text-center text-red-500">Error loading claims. Please try again.</td></tr>';
        });
    }

    function renderClaimsTable(claims) {
        const tbody = document.getElementById('claimsTableBody');
        tbody.innerHTML = '';
        document.getElementById('claimListingCount').textContent = claims.length + (claims.length === 1 ? ' pending claim' : ' pending claims');

        if (claims.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-12 text-center text-gray-400">No awaiting payout claims found for this employee.</td></tr>';
            document.getElementById('selectAllCheckbox').checked = false;
            updateActionBar();
            return;
        }

        claims.forEach(c => {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-50 transition-colors';
            const isChecked = selectedClaimIds.has(c.id);

            let typeBadge = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800">' + esc(c.claimTypeLabel || c.claimType) + '</span>';
            if (c.claimType === 'MILEAGE') {
                typeBadge = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-blue-50 text-blue-700">Mileage</span>';
            } else if (c.claimType === 'MEDICAL') {
                typeBadge = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-emerald-50 text-emerald-700">Medical</span>';
            } else if (c.claimType === 'ACCOMMODATION') {
                typeBadge = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-purple-50 text-purple-700">Accommodation</span>';
            } else if (c.claimType === 'ADVANCE') {
                typeBadge = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700">Cash Advance</span>';
            }

            let desc = c.remarks || '—';
            if (c.origin && c.destination) {
                desc = c.origin + ' → ' + c.destination + (c.remarks ? ' (' + c.remarks + ')' : '');
            } else if (c.location) {
                desc = c.location + (c.remarks ? ' (' + c.remarks + ')' : '');
            }

            let receiptCol = '<span class="text-xs text-gray-400">—</span>';
            if (c.receiptUrl && c.receiptUrl.trim() !== '') {
                receiptCol = '<a href="' + esc(UPLOADS_BASE + encodeURI(c.receiptUrl)) + '" target="_blank" class="inline-flex items-center gap-1 text-xs text-blue-600 hover:underline"><span class="material-symbols-outlined text-sm">visibility</span> View</a>';
            }

            const safeDesc = esc(desc);
            let detailsLabel = 'View Details';
            if (c.claimType === 'PURCHASE') {
                const itemCount = (c.items || []).length;
                detailsLabel = 'View Details (' + itemCount + (itemCount === 1 ? ' item' : ' items') + ')';
            }
            const descCell =
                '<td class="py-3 px-4 text-xs text-gray-800 max-w-xs">' +
                    '<div class="truncate" title="' + safeDesc + '">' + safeDesc + '</div>' +
                    '<button type="button" onclick="openClaimDetailsModal(' + Number(c.id) + ')" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline">' +
                        '<span class="material-symbols-outlined text-sm">list_alt</span> ' + detailsLabel +
                    '</button>' +
                '</td>';

            tr.innerHTML =
                '<td class="py-3 px-4 text-center">' +
                    '<input type="checkbox" value="' + Number(c.id) + '" onchange="toggleClaim(' + Number(c.id) + ', this.checked)" ' +
                    (isChecked ? 'checked' : '') + ' class="claim-checkbox rounded border-gray-300 text-primary focus:ring-primary w-4 h-4 cursor-pointer" />' +
                '</td>' +
                '<td class="py-3 px-4 font-mono font-bold text-xs text-gray-700">#' + Number(c.id) + '</td>' +
                '<td class="py-3 px-4 text-xs text-gray-600">' + esc(c.purchaseDate || c.proposedDate || '—') + '</td>' +
                '<td class="py-3 px-4">' + typeBadge + '</td>' +
                descCell +
                '<td class="py-3 px-4 text-center">' + receiptCol + '</td>' +
                '<td class="py-3 px-6 text-right font-black text-gray-900">RM ' + parseFloat(c.amount).toFixed(2) + '</td>';

            tbody.appendChild(tr);
        });

        updateActionBar();
    }

    // ── View Details (shared GlosevModal, same look as the Approval page) ──
    function openClaimDetailsModal(claimId) {
        const c = (currentStaff.claims || []).find(x => x.id === claimId);
        if (!c) return;

        const isMileage = c.claimType === 'MILEAGE';
        const isAdvance = c.claimType === 'ADVANCE' || c.claimType === 'CASH_ADV';
        const hasRoute = !!(c.origin && c.destination);

        GlosevModal.open({
            title: (c.claimTypeLabel || 'Claim') + ' Details',
            badge: GlosevModal.claimStatus(c.status),
            body: GlosevModal.claimBody({
                employee:      currentStaff.name,
                employeeSub:   currentStaff.dept,
                type:          c.claimType,
                typeLabel:     c.claimTypeLabel,
                amount:        c.amount,
                date:          isAdvance ? (c.proposedDate || c.purchaseDate) : (c.purchaseDate || c.proposedDate),
                status:        c.status,
                remarks:       c.remarks,
                location:      c.location,
                receipt:       c.receiptUrl,
                origin:        c.origin,
                destination:   c.destination,
                distance:      c.distance,
                tripType:      c.tripType,
                tripBreakdown: c.tripBreakdown,
                tolls:         c.tolls || [],
                items:         c.items || [],
                approvedAt:    c.approvedAt,
                escalation:    c.escalationLevel,
                amendedAt:     c.amendedAt,
                amendedReason: c.amendmentReason,
                fare:          isMileage ? { rate: c.mileageRate, tollTotal: c.totalTolls } : null,
                map:           isMileage && hasRoute,
                uploadsBase:   UPLOADS_BASE
            }),
            onOpen: function (modalBody) {
                const mapBox = modalBody.querySelector('.modal-route-map');
                if (mapBox) setTimeout(() => GlosevModal.renderRoute(c.origin, c.destination, mapBox), 150);
            }
        });
    }

    // ── Claim Selection Handlers ────────────────────────────────────────
    function toggleClaim(claimId, checked) {
        if (checked) { selectedClaimIds.add(claimId); } else { selectedClaimIds.delete(claimId); }
        document.getElementById('selectAllCheckbox').checked = currentStaff.claims.length > 0 && selectedClaimIds.size === currentStaff.claims.length;
        updateActionBar();
    }

    function toggleSelectAllClaims(masterCheckbox) {
        const checked = masterCheckbox.checked;
        selectedClaimIds.clear();
        if (checked) { currentStaff.claims.forEach(c => selectedClaimIds.add(c.id)); }
        document.querySelectorAll('.claim-checkbox').forEach(cb => { cb.checked = checked; });
        updateActionBar();
    }

    function clearClaimSelection() {
        selectedClaimIds.clear();
        document.getElementById('selectAllCheckbox').checked = false;
        document.querySelectorAll('.claim-checkbox').forEach(cb => { cb.checked = false; });
        updateActionBar();
    }

    function updateActionBar() {
        const count = selectedClaimIds.size;
        let sum = 0.00;
        currentStaff.claims.forEach(c => { if (selectedClaimIds.has(c.id)) { sum += parseFloat(c.amount) || 0; } });

        document.getElementById('barSelectedCount').textContent = count + (count === 1 ? ' Claim Selected' : ' Claims Selected');
        document.getElementById('barSelectedTotal').textContent = 'RM ' + sum.toFixed(2);
        document.getElementById('btnOpenProcessModal').disabled = (count === 0);
        document.getElementById('btnOpenBlockModal').disabled = (count === 0);
    }

    // ── View 3: Modal & Receipt Upload ──────────────────────────────────
    function openPayoutModal() {
        if (selectedClaimIds.size === 0) return;

        let sum = 0.00;
        const items = [];
        currentStaff.claims.forEach(c => {
            if (selectedClaimIds.has(c.id)) { sum += parseFloat(c.amount) || 0; items.push(c); }
        });

        const count = selectedClaimIds.size;
        document.getElementById('modalHeading').textContent = count === 1 ? 'Process Individual Claim Payout' : 'Process Bulk Claim Payout';
        document.getElementById('modalStaffName').textContent = currentStaff.name + ' (' + currentStaff.dept + ')';
        document.getElementById('modalClaimScope').textContent = count + (count === 1 ? ' claim selected' : ' claims selected in bulk');
        document.getElementById('modalTotalAmount').textContent = 'RM ' + sum.toFixed(2);

        document.getElementById('formStaffId').value = currentStaff.id;
        document.getElementById('formClaimIds').value = Array.from(selectedClaimIds).join(',');
        document.getElementById('formShownTotal').value = sum.toFixed(2);

        const modalList = document.getElementById('modalClaimsList');
        modalList.innerHTML = '';
        items.forEach(c => {
            const div = document.createElement('div');
            div.className = 'p-2.5 flex items-center justify-between bg-white';
            div.innerHTML =
                '<div>' +
                    '<span class="font-bold text-gray-800">#' + Number(c.id) + '</span> ' +
                    '<span class="text-gray-500 font-medium ml-1">' + esc(c.claimTypeLabel || c.claimType) + '</span>' +
                    '<div class="text-[11px] text-gray-400">' + esc(c.purchaseDate || c.proposedDate || 'No date') + '</div>' +
                '</div>' +
                '<div class="font-bold text-gray-900">RM ' + parseFloat(c.amount).toFixed(2) + '</div>';
            modalList.appendChild(div);
        });

        document.getElementById('receiptFileInput').value = '';
        document.getElementById('selectedFileName').textContent = '';
        document.getElementById('payoutModal').classList.remove('hidden');
    }

    function closePayoutModal() {
        document.getElementById('payoutModal').classList.add('hidden');
    }

    function handleFileSelected(input) {
        const fileNameDisplay = document.getElementById('selectedFileName');
        if (input.files && input.files[0]) {
            const file = input.files[0];
            fileNameDisplay.textContent = 'Selected: ' + file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
        } else {
            fileNameDisplay.textContent = '';
        }
    }

    // Drag and drop support
    const dropZone = document.getElementById('dropZone');
    ['dragenter', 'dragover'].forEach(eventName => {
        dropZone.addEventListener(eventName, e => { e.preventDefault(); e.stopPropagation(); dropZone.classList.add('border-primary', 'bg-red-50/20'); }, false);
    });
    ['dragleave', 'drop'].forEach(eventName => {
        dropZone.addEventListener(eventName, e => { e.preventDefault(); e.stopPropagation(); dropZone.classList.remove('border-primary', 'bg-red-50/20'); }, false);
    });
    dropZone.addEventListener('drop', e => {
        const files = e.dataTransfer.files;
        if (files && files.length > 0) {
            const fileInput = document.getElementById('receiptFileInput');
            fileInput.files = files;
            handleFileSelected(fileInput);
        }
    });

    // ── Submit Payout (POST) ────────────────────────────────────────────
    function submitPayout(event) {
        event.preventDefault();

        const fileInput = document.getElementById('receiptFileInput');
        if (!fileInput.files || fileInput.files.length === 0) {
            showToast('Please upload a bank transfer slip or proof of payment.', 'error');
            return;
        }

        const btnSubmit = document.getElementById('btnConfirmSubmit');
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="material-symbols-outlined text-sm animate-spin">refresh</span> Processing Payout...';

        const formData = new FormData(document.getElementById('payoutForm'));

        fetch(PAYOUT_URLS.process, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<span class="material-symbols-outlined text-sm">payments</span> Confirm &amp; Complete Payout';

            if (data.success) {
                closePayoutModal();
                showToast(data.message || 'Payout successfully processed!', 'success');

                currentStaff.claims = currentStaff.claims.filter(c => !selectedClaimIds.has(c.id));
                selectedClaimIds.clear();
                renderClaimsTable(currentStaff.claims);

                if (currentStaff.claims.length === 0) {
                    setTimeout(() => { window.location.href = PAYOUT_URLS.index; }, 1200);
                }
            } else {
                showToast(data.error || 'Payout processing failed', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<span class="material-symbols-outlined text-sm">payments</span> Confirm &amp; Complete Payout';
            showToast('Network or server error while executing payout.', 'error');
        });
    }

    // ── Block Payment (new, 22 Dec 2026): the remark is required ─────────
    function openBlockModal() {
        if (selectedClaimIds.size === 0) return;
        let sum = 0.00;
        const list = document.getElementById('blockClaimsList');
        list.innerHTML = '';
        currentStaff.claims.forEach(c => {
            if (!selectedClaimIds.has(c.id)) return;
            sum += parseFloat(c.amount) || 0;
            const div = document.createElement('div');
            div.className = 'p-2.5 flex items-center justify-between bg-white';
            div.innerHTML =
                '<div><span class="font-bold text-gray-800">#' + Number(c.id) + '</span> ' +
                '<span class="text-gray-500 font-medium ml-1">' + esc(c.claimTypeLabel || c.claimType) + '</span>' +
                '<div class="text-[11px] text-gray-400">' + esc(c.purchaseDate || c.proposedDate || 'No date') + '</div></div>' +
                '<div class="font-bold text-gray-900">RM ' + parseFloat(c.amount).toFixed(2) + '</div>';
            list.appendChild(div);
        });
        const count = selectedClaimIds.size;
        document.getElementById('blockModalHeading').textContent = count === 1 ? 'Block Payment of 1 Claim' : 'Block Payment of ' + count + ' Claims';
        document.getElementById('blockStaffName').textContent = currentStaff.name + ' (' + currentStaff.dept + ')';
        document.getElementById('blockScope').textContent = count + (count === 1 ? ' claim' : ' claims');
        document.getElementById('blockTotalAmount').textContent = 'RM ' + sum.toFixed(2);
        document.getElementById('blockStaffId').value = currentStaff.id;
        document.getElementById('blockClaimIds').value = Array.from(selectedClaimIds).join(',');
        const reason = document.getElementById('blockReason');
        reason.value = '';
        onBlockReasonInput();
        document.getElementById('blockReasonError').classList.add('hidden');
        document.getElementById('blockModal').classList.remove('hidden');
        setTimeout(() => reason.focus(), 50);
    }

    function closeBlockModal() {
        document.getElementById('blockModal').classList.add('hidden');
    }

    function onBlockReasonInput() {
        const reason = document.getElementById('blockReason');
        document.getElementById('blockReasonCount').textContent = reason.value.length;
        if (reason.value.trim() !== '') {
            document.getElementById('blockReasonError').classList.add('hidden');
            reason.classList.remove('border-red-500');
        }
    }

    function resetBlockButton() {
        const btn = document.getElementById('btnConfirmBlock');
        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined text-sm">block</span> <span>Block Payment</span>';
    }

    function submitBlock(event) {
        event.preventDefault();
        const reason = document.getElementById('blockReason');
        if (reason.value.trim() === '') {
            document.getElementById('blockReasonError').classList.remove('hidden');
            reason.classList.add('border-red-500');
            reason.focus();
            return;
        }
        const btn = document.getElementById('btnConfirmBlock');
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined text-sm animate-spin">refresh</span> Blocking...';

        fetch(PAYOUT_URLS.block, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: new FormData(document.getElementById('blockForm'))
        })
        .then(res => res.json())
        .then(data => {
            resetBlockButton();
            if (data.success) {
                closeBlockModal();
                showToast(data.message || 'Payment blocked.', 'success');
                // as after a payout: the blocked claims leave the list; when none are left the page reloads
                currentStaff.claims = currentStaff.claims.filter(c => !selectedClaimIds.has(c.id));
                selectedClaimIds.clear();
                renderClaimsTable(currentStaff.claims);
                if (currentStaff.claims.length === 0) {
                    setTimeout(() => { window.location.href = PAYOUT_URLS.index; }, 1500);
                }
            } else {
                showToast(data.error || 'The payment could not be blocked.', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            resetBlockButton();
            showToast('Network or server error while blocking the payment.', 'error');
        });
    }

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !document.getElementById('blockModal').classList.contains('hidden')) closeBlockModal();
    });

    // ── Toast Notifications ─────────────────────────────────────────────
    function showToast(msg, type) {
        const toast = document.getElementById('payoutToast');
        const icon = document.getElementById('payoutToastIcon');
        document.getElementById('payoutToastMsg').textContent = msg;
        if (type === 'success') {
            toast.className = 'fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-semibold bg-emerald-50 text-emerald-800 border-emerald-200 transition-all duration-300';
            icon.textContent = 'check_circle';
            icon.className = 'material-symbols-outlined text-lg shrink-0 text-emerald-600';
        } else {
            toast.className = 'fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-semibold bg-red-50 text-red-800 border-red-200 transition-all duration-300';
            icon.textContent = 'error';
            icon.className = 'material-symbols-outlined text-lg shrink-0 text-red-600';
        }
        toast.classList.remove('hidden');
        setTimeout(() => { hideToast(); }, 5000);
    }

    function hideToast() {
        const toast = document.getElementById('payoutToast');
        if (toast) toast.classList.add('hidden');
    }

    // Check for URL query params (success / error)
    window.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('success')) {
            showToast(urlParams.get('success'), 'success');
        } else if (urlParams.has('error')) {
            showToast(urlParams.get('error'), 'error');
        }
    });
</script>
@endpush
