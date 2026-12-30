{{-- Replaces: hrms-java/HRMS/web/superadmin_history.jsp --}}
@extends('layouts.admin')

@push('head')
<link rel="stylesheet" href="{{ asset('assets/css/style.css') }}?v=1.1" />
<!-- jsPDF & AutoTable for Branded Executive PDF Reporting -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<style>
    .cat-pill-active {
        background-color: #fef2f2;
        color: #b7131a;
        border-color: #fecaca;
        font-weight: 700;
    }
</style>
@endpush

@section('content')
<div class="space-y-6">

        <!-- ── Page Header & Summary KPI Strip ────────────────────────────── -->
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-4 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-primary border border-red-200">
                        SUPERADMIN MASTER VIEW
                    </span>
                    <span class="text-xs text-gray-500">Unrestricted Company-Wide Transactions</span>
                </div>
                <h1 class="text-lg font-bold text-gray-900 mt-1">Company-Wide Transaction History &amp; Audit Export</h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    Inspect and export all Leave, Claim, Activity, and Attendance records across every department and hierarchy level.
                </p>
            </div>

            <!-- Quick Category Counter Pills -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 shrink-0">
                <button type="button" onclick="setCategory('leave')" id="pill-leave"
                        class="bg-white border border-gray-200 rounded-lg shadow-sm px-3 py-2 text-left transition-colors hover:bg-gray-50 cursor-pointer">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Leaves</p>
                    <p class="text-base font-bold text-gray-800">{{ count($globalLeaves) }}</p>
                </button>
                <button type="button" onclick="setCategory('claim')" id="pill-claim"
                        class="bg-white border border-gray-200 rounded-lg shadow-sm px-3 py-2 text-left transition-colors hover:bg-gray-50 cursor-pointer">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Claims</p>
                    <p class="text-base font-bold text-gray-800">{{ count($globalClaims) }}</p>
                </button>
                <button type="button" onclick="setCategory('activity')" id="pill-activity"
                        class="bg-white border border-gray-200 rounded-lg shadow-sm px-3 py-2 text-left transition-colors hover:bg-gray-50 cursor-pointer">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Activities</p>
                    <p class="text-base font-bold text-gray-800">{{ count($globalActivities) }}</p>
                </button>
                <button type="button" onclick="setCategory('attendance')" id="pill-attendance"
                        class="bg-white border border-gray-200 rounded-lg shadow-sm px-3 py-2 text-left transition-colors hover:bg-gray-50 cursor-pointer">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Attendance</p>
                    <p class="text-base font-bold text-gray-800">{{ count($globalAttendance) }}</p>
                </button>
            </div>
        </div>

        <!-- ── Filter Toolbar ─────────────────────────────────────────────── -->
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-4 space-y-3">
            <div class="flex flex-wrap items-end gap-3">

                <!-- 1. Category Dropdown -->
                <div class="w-full sm:w-44">
                    <label for="categoryFilter" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                        Category
                    </label>
                    <select id="categoryFilter" onchange="onCategoryChange()"
                            class="w-full text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 px-3">
                        <option value="leave" @selected($activeCategory === 'leave')>Leave</option>
                        <option value="claim" @selected($activeCategory === 'claim')>Claim</option>
                        <option value="activity" @selected($activeCategory === 'activity')>Activity</option>
                        <option value="attendance" @selected($activeCategory === 'attendance')>Attendance</option>
                    </select>
                </div>

                <!-- 2. Date Filter Dropdown -->
                <div class="w-full sm:w-48">
                    <label for="dateFilter" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                        Date Filter
                    </label>
                    <select id="dateFilter" onchange="onDateFilterChange()"
                            class="w-full text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 px-3">
                        <option value="ALL" @selected($activeDateFilter === 'ALL')>All Dates</option>
                        <option value="SPECIFIC_DATE" @selected($activeDateFilter === 'SPECIFIC_DATE')>Specific Date</option>
                        <option value="THIS_WEEK" @selected($activeDateFilter === 'THIS_WEEK')>This Week</option>
                        <option value="THIS_MONTH" @selected($activeDateFilter === 'THIS_MONTH')>This Month</option>
                        <option value="THIS_YEAR" @selected($activeDateFilter === 'THIS_YEAR')>This Year</option>
                        <option value="CUSTOM" @selected($activeDateFilter === 'CUSTOM')>Custom Range</option>
                    </select>
                </div>

                <!-- Conditional Specific Date Input -->
                <div id="specificDateWrapper" class="hidden items-end gap-2">
                    <div>
                        <label for="specificDateInput" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                            Select Date
                        </label>
                        <input type="date" id="specificDateInput" value="{{ $specificDate }}" onchange="applyGlobalFilters()"
                               class="text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 px-3" />
                    </div>
                </div>

                <!-- Conditional Custom Range Inputs -->
                <div id="customRangeWrapper" class="hidden items-end gap-2">
                    <div>
                        <label for="customStartDate" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                            From Date
                        </label>
                        <input type="date" id="customStartDate" value="{{ $startDate }}" onchange="applyGlobalFilters()"
                               class="text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 px-3" />
                    </div>
                    <div>
                        <label for="customEndDate" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                            To Date
                        </label>
                        <input type="date" id="customEndDate" value="{{ $endDate }}" onchange="applyGlobalFilters()"
                               class="text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 px-3" />
                    </div>
                </div>

                <!-- 3. Staff Name / ID Searchable Input + Dropdown -->
                <div class="flex-1 min-w-[220px]">
                    <label for="staffSearchInput" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                        Staff Name / Staff ID
                    </label>
                    <div class="relative">
                        <input type="text" id="staffSearchInput" list="globalStaffList"
                               value="{{ $staffFilter }}"
                               oninput="applyGlobalFilters()"
                               placeholder="Search or select Staff Name / ID (e.g. EMP-10004, Wan Aini)..."
                               class="w-full text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 pl-9 pr-3" />
                        <span class="material-symbols-outlined text-gray-400 text-[18px] absolute left-2.5 top-2.5 pointer-events-none">person_search</span>
                        <datalist id="globalStaffList">
                            @foreach ($allEmployees as $emp)
                                <option value="{{ $emp->full_name }}">EMP-{{ $emp->id }} &bull; {{ $emp->dept_name }}</option>
                                <option value="EMP-{{ $emp->id }}">{{ $emp->full_name }} &bull; {{ $emp->dept_name }}</option>
                            @endforeach
                        </datalist>
                    </div>
                </div>

                <!-- 4. Status Filter -->
                <div class="w-full sm:w-40">
                    <label for="statusFilter" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                        Status
                    </label>
                    <select id="statusFilter" onchange="applyGlobalFilters()"
                            class="w-full text-sm rounded-lg border-gray-300 focus:border-primary focus:ring-primary py-2 px-3">
                        <option value="">All Statuses</option>
                        <option value="APPROVED">Approved</option>
                        <option value="COMPLETED">Completed</option>
                        <option value="PENDING">Pending</option>
                        <option value="REJECTED">Rejected</option>
                        <option value="BLOCKED">Payment Blocked</option>
                        <option value="PRESENT">Present</option>
                        <option value="LATE">Late</option>
                        <option value="EXPIRED">Expired</option>
                        <option value="CANCELLED">Cancelled</option>
                    </select>
                </div>

                <!-- Reset Button -->
                <div>
                    <button type="button" onclick="resetGlobalFilters()"
                            class="text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 font-semibold py-2 px-3.5 rounded-lg inline-flex items-center gap-1.5 transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px]">restart_alt</span>
                        Reset
                    </button>
                </div>

                <!-- Prominent Red Export Global Report (PDF) Button -->
                <div>
                    <button type="button" id="exportGlobalPdfBtn" onclick="exportGlobalReportPdf()"
                            class="bg-[#b7131a] hover:bg-red-800 text-white font-semibold text-sm py-2 px-4 rounded-lg shadow-sm inline-flex items-center gap-2 transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[18px]">picture_as_pdf</span>
                        Export Global Report (PDF)
                    </button>
                </div>
            </div>

            <!-- Active Filter Status Bar -->
            <div class="flex items-center justify-between pt-2 border-t border-gray-100 text-xs text-gray-500">
                <div id="activeFilterSummary">
                    Showing company-wide records across all departments.
                </div>
                <div class="font-semibold text-gray-700">
                    Visible Records: <span id="visibleRecordCount">0</span>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════════════════
             DYNAMIC DATA TABLES BY CATEGORY
        ═══════════════════════════════════════════════════════════════════ -->

        <!-- 1. LEAVE TRANSACTIONS TABLE -->
        <section id="section-global-leave" class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between bg-gray-50/60">
                <div>
                    <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Company-Wide Leave Applications</h2>
                    <p class="text-xs text-gray-500">All employee leave records across all departments</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="tbl-global-leave" class="w-full text-left border-collapse text-sm m-slim">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <th class="py-3 px-4" data-m="hide">Staff ID</th>
                            <th class="py-3 px-4">Employee Name</th>
                            <th class="py-3 px-4" data-m="hide">Department</th>
                            <th class="py-3 px-4">Leave Type</th>
                            <th data-m="nowrap" class="py-3 px-4">Start Date</th>
                            <th class="py-3 px-4" data-m="hide">End Date</th>
                            <th class="py-3 px-4 text-center" data-m="hide">Days</th>
                            <th class="py-3 px-4" data-m="hide">Remarks</th>
                            <th data-m="nowrap" class="py-3 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                            @if ($globalLeaves->isEmpty())
                                <tr>
                                    <td colspan="9" class="py-8 text-center text-gray-400">No leave records found.</td>
                                </tr>
                            @else
                                @foreach ($globalLeaves as $lr)
                                    <tr class="hover:bg-gray-50 transition-colors global-row"
                                        data-category="leave"
                                        data-staff="EMP-{{ $lr->user_id }} {{ $lr->user_id }} {{ $lr->employee_name }} {{ $lr->department_name }}"
                                        data-date="{{ $lr->start_date?->format('Y-m-d') }}"
                                        data-end-date="{{ $lr->end_date?->format('Y-m-d') }}"
                                        data-status="{{ $lr->status }}">
                                        <td class="py-3 px-4 font-mono text-xs font-semibold text-gray-600 whitespace-nowrap">EMP-{{ $lr->user_id }}</td>
                                        <td class="py-3 px-4 font-semibold text-gray-900 whitespace-nowrap">{{ $lr->employee_name }}</td>
                                        <td class="py-3 px-4 text-gray-600 whitespace-nowrap">{{ $lr->department_name ?: 'General' }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                {{ $lr->typeLabel() }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $lr->start_date?->format('Y-m-d') }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $lr->end_date?->format('Y-m-d') }}</td>
                                        <td class="py-3 px-4 text-center font-semibold">{{ $lr->days() }}</td>
                                        <td class="py-3 px-4 max-w-xs truncate" title="{{ $lr->remarks }}">{{ $lr->remarks ?: '—' }}</td>
                                        <td class="py-3 px-4 text-center whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border
                                                {{ match ($lr->status) { 'APPROVED' => 'bg-green-50 text-green-700 border-green-200', 'COMPLETED' => 'bg-gray-100 text-gray-800 border-gray-300', 'REJECTED' => 'bg-red-50 text-red-700 border-red-200', 'EXPIRED', 'CANCELLED' => 'bg-gray-100 text-gray-600 border-gray-200', default => 'bg-amber-50 text-amber-700 border-amber-200' } }}">
                                                {{ $lr->status }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 2. CLAIM TRANSACTIONS TABLE -->
        <section id="section-global-claim" class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between bg-gray-50/60">
                <div>
                    <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Company-Wide Expense Claims</h2>
                    <p class="text-xs text-gray-500">All reimbursement and advance claims across the organization</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="tbl-global-claim" class="w-full text-left border-collapse text-sm m-slim">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <th class="py-3 px-4" data-m="hide">Staff ID</th>
                            <th class="py-3 px-4">Employee Name</th>
                            <th class="py-3 px-4" data-m="hide">Department</th>
                            <th class="py-3 px-4">Claim Type</th>
                            <th data-m="nowrap" class="py-3 px-4">Claim Date</th>
                            <th data-m="nowrap" class="py-3 px-4 text-right">Claim Amount (RM)</th>
                            <th class="py-3 px-4" data-m="hide">Remarks / Route</th>
                            <th data-m="nowrap" class="py-3 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                            @if ($globalClaims->isEmpty())
                                <tr>
                                    <td colspan="8" class="py-8 text-center text-gray-400">No claim records found.</td>
                                </tr>
                            @else
                                @foreach ($globalClaims as $cl)
                                    @php($claimEffDate = ($cl->purchase_date ?? $cl->created_at)?->format('Y-m-d'))
                                    <tr class="hover:bg-gray-50 transition-colors global-row"
                                        data-category="claim"
                                        data-staff="EMP-{{ $cl->user_id }} {{ $cl->user_id }} {{ $cl->employee_name }} {{ $cl->department_name }}"
                                        data-date="{{ $claimEffDate }}"
                                        data-end-date="{{ $claimEffDate }}"
                                        data-status="{{ $cl->status }}">
                                        <td class="py-3 px-4 font-mono text-xs font-semibold text-gray-600 whitespace-nowrap">EMP-{{ $cl->user_id }}</td>
                                        <td class="py-3 px-4 font-semibold text-gray-900 whitespace-nowrap">{{ $cl->employee_name }}</td>
                                        <td class="py-3 px-4 text-gray-600 whitespace-nowrap">{{ $cl->department_name ?: 'General' }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                {{ $cl->typeLabel() }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $claimEffDate }}</td>
                                        <td class="py-3 px-4 text-right font-bold text-gray-900 whitespace-nowrap">
                                            RM {{ $cl->amount === null ? '' : number_format((float) $cl->amount, 2) }}
                                        </td>
                                        <td class="py-3 px-4 max-w-xs truncate" title="{{ $cl->remarks }}">{{ $cl->remarks ?: '—' }}</td>
                                        <td class="py-3 px-4 text-center whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border
                                                {{ match ($cl->status) { 'COMPLETED', 'APPROVED' => 'bg-green-50 text-green-700 border-green-200', 'REJECTED', 'BLOCKED' => 'bg-red-50 text-red-700 border-red-200', 'EXPIRED' => 'bg-gray-100 text-gray-600 border-gray-200', default => 'bg-amber-50 text-amber-700 border-amber-200' } }}">
                                                {{ $cl->status }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 3. ACTIVITY TRANSACTIONS TABLE -->
        <section id="section-global-activity" class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between bg-gray-50/60">
                <div>
                    <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Company-Wide Off-Site Activities</h2>
                    <p class="text-xs text-gray-500">All meetings, trainings, outstation visits, and support logs</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="tbl-global-activity" class="w-full text-left border-collapse text-sm m-slim">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <th class="py-3 px-4" data-m="hide">Staff ID</th>
                            <th class="py-3 px-4">Employee Name</th>
                            <th class="py-3 px-4" data-m="hide">Department</th>
                            <th class="py-3 px-4" data-m="hide">Category</th>
                            <th class="py-3 px-4">Activity Name</th>
                            <th data-m="nowrap" class="py-3 px-4">Activity Date</th>
                            <th class="py-3 px-4" data-m="hide">Time</th>
                            <th class="py-3 px-4" data-m="hide">Location / Client</th>
                            <th data-m="nowrap" class="py-3 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                            @if ($globalActivities->isEmpty())
                                <tr>
                                    <td colspan="9" class="py-8 text-center text-gray-400">No activity records found.</td>
                                </tr>
                            @else
                                @foreach ($globalActivities as $ar)
                                    <tr class="hover:bg-gray-50 transition-colors global-row"
                                        data-category="activity"
                                        data-staff="EMP-{{ $ar->user_id }} {{ $ar->user_id }} {{ $ar->employee_name }} {{ $ar->department_name }}"
                                        data-date="{{ $ar->activity_date?->format('Y-m-d') }}"
                                        data-end-date="{{ $ar->activity_date?->format('Y-m-d') }}"
                                        data-status="{{ $ar->status }}">
                                        <td class="py-3 px-4 font-mono text-xs font-semibold text-gray-600 whitespace-nowrap">EMP-{{ $ar->user_id }}</td>
                                        <td class="py-3 px-4 font-semibold text-gray-900 whitespace-nowrap">{{ $ar->employee_name }}</td>
                                        <td class="py-3 px-4 text-gray-600 whitespace-nowrap">{{ $ar->department_name ?: 'General' }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200">
                                                {{ $ar->categoryLabel() }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 font-medium text-gray-900 max-w-[200px] truncate" title="{{ $ar->activity_name }}">{{ $ar->activity_name }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $ar->activity_date?->format('Y-m-d') }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap text-xs text-gray-600">{{ $ar->formattedTime() }}</td>
                                        <td class="py-3 px-4 max-w-[200px] truncate" title="{{ $ar->location }} {{ $ar->client_name }}">
                                            {{ $ar->location ?: '—' }}
                                            @if ((string) $ar->client_name !== '') ({{ $ar->client_name }})@endif
                                        </td>
                                        <td class="py-3 px-4 text-center whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border
                                                {{ match ($ar->status) { 'APPROVED' => 'bg-green-50 text-green-700 border-green-200', 'REJECTED' => 'bg-red-50 text-red-700 border-red-200', 'EXPIRED' => 'bg-gray-100 text-gray-600 border-gray-200', default => 'bg-amber-50 text-amber-700 border-amber-200' } }}">
                                                {{ $ar->status }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 4. ATTENDANCE TRANSACTIONS TABLE -->
        <section id="section-global-attendance" class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between bg-gray-50/60">
                <div>
                    <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Company-Wide Attendance Logs</h2>
                    <p class="text-xs text-gray-500">All daily punch-in, punch-out, work mode, and attendance statuses</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="tbl-global-attendance" class="w-full text-left border-collapse text-sm m-slim">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-600">
                            <th class="py-3 px-4" data-m="hide">Staff ID</th>
                            <th class="py-3 px-4">Employee Name</th>
                            <th class="py-3 px-4" data-m="hide">Department</th>
                            <th data-m="nowrap" class="py-3 px-4">Date</th>
                            <th class="py-3 px-4" data-m="hide">Work Mode</th>
                            <th class="py-3 px-4">Punch In</th>
                            <th class="py-3 px-4">Punch Out</th>
                            <th class="py-3 px-4 text-center" data-m="hide">Hours</th>
                            <th class="py-3 px-4 text-center" data-m="hide">Total Overtime</th>
                            <th data-m="nowrap" class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4" data-m="hide">Location</th>
                            <th class="py-3 px-4" data-m="hide">Remarks</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                            @if ($globalAttendance->isEmpty())
                                <tr>
                                    <td colspan="12" class="py-8 text-center text-gray-400">No attendance logs found.</td>
                                </tr>
                            @else
                                @foreach ($globalAttendance as $att)
                                    <tr class="hover:bg-gray-50 transition-colors global-row"
                                        data-category="attendance"
                                        data-staff="EMP-{{ $att->user_id }} {{ $att->user_id }} {{ $att->employee_name }} {{ $att->department_name }}"
                                        data-date="{{ $att->attendance_date?->format('Y-m-d') }}"
                                        data-end-date="{{ $att->attendance_date?->format('Y-m-d') }}"
                                        data-status="{{ $att->statusCode() }}"
                                        data-ot="{{ $att->overtimeText() }}">
                                        <td class="py-3 px-4 font-mono text-xs font-semibold text-gray-600 whitespace-nowrap">EMP-{{ $att->user_id }}</td>
                                        <td class="py-3 px-4 font-semibold text-gray-900 whitespace-nowrap">{{ $att->employee_name }}</td>
                                        <td class="py-3 px-4 text-gray-600 whitespace-nowrap">{{ $att->department_name ?: 'General' }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $att->attendance_date?->format('Y-m-d') }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-700 border border-gray-200">
                                                {{ $att->mode() }}
                                            </span>
                                            @if ($att->shiftLabel())<div class="text-[11px] font-semibold text-gray-500 mt-0.5">{{ $att->shiftLabel() }}</div>@endif
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $att->clockInText() }}</td>
                                        <td class="py-3 px-4 whitespace-nowrap">{{ $att->clockOutText() }}</td>
                                        <td class="py-3 px-4 text-center font-semibold">{{ $att->hours() }}</td>
                                        <td class="py-3 px-4 text-center whitespace-nowrap {{ $att->overtimeMinutes() > 0 ? 'text-green-600 font-bold' : 'text-gray-500' }}">
                                            {{ $att->overtimeText() }}
                                        </td>
                                        <td class="py-3 px-4 text-center whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border
                                                {{ match ($att->statusCode()) { 'PRESENT' => 'bg-green-50 text-green-700 border-green-200', 'LATE' => 'bg-red-50 text-red-700 border-red-200', default => 'bg-amber-50 text-amber-700 border-amber-200' } }}">
                                                {{ $att->statusCode() }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 max-w-[160px] truncate text-xs text-gray-600" title="{{ $att->location() }}">
                                            {{ $att->location() }}
                                        </td>
                                        <td class="py-3 px-4 max-w-xs truncate text-xs text-gray-500" title="{{ $att->remarks }}">
                                            {{ $att->remarks ?: '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                    </tbody>
                </table>
            </div>
        </section>
</div>
@endsection

@push('scripts')
<script>
    const logoBase64 = '{!! \App\Services\PdfExport::logoBase64() !!}';
    const CATEGORIES = ['leave', 'claim', 'activity', 'attendance'];
    const CATEGORY_LABELS = {
        leave:      'Leave',
        claim:      'Claim',
        activity:   'Activity',
        attendance: 'Attendance'
    };

    function setCategory(cat) {
        const sel = document.getElementById('categoryFilter');
        if (sel) {
            sel.value = cat;
            onCategoryChange();
        }
    }

    function onCategoryChange() {
        const activeCat = document.getElementById('categoryFilter').value || 'leave';
        CATEGORIES.forEach(c => {
            const sec = document.getElementById('section-global-' + c);
            const pill = document.getElementById('pill-' + c);
            if (sec) sec.classList.toggle('hidden', c !== activeCat);
            if (pill) pill.classList.toggle('cat-pill-active', c === activeCat);
        });
        applyGlobalFilters();
    }

    function onDateFilterChange() {
        const mode = document.getElementById('dateFilter').value;
        const specWrap = document.getElementById('specificDateWrapper');
        const custWrap = document.getElementById('customRangeWrapper');

        if (specWrap) {
            specWrap.classList.toggle('hidden', mode !== 'SPECIFIC_DATE');
            specWrap.classList.toggle('flex', mode === 'SPECIFIC_DATE');
        }
        if (custWrap) {
            custWrap.classList.toggle('hidden', mode !== 'CUSTOM');
            custWrap.classList.toggle('flex', mode === 'CUSTOM');
        }
        applyGlobalFilters();
    }

    function parseIsoLocal(isoStr) {
        if (!isoStr || typeof isoStr !== 'string') return null;
        const clean = isoStr.trim().substring(0, 10);
        const parts = clean.split('-');
        if (parts.length !== 3) return null;
        const y = parseInt(parts[0], 10);
        const m = parseInt(parts[1], 10) - 1;
        const d = parseInt(parts[2], 10);
        if (isNaN(y) || isNaN(m) || isNaN(d)) return null;
        return new Date(y, m, d, 0, 0, 0, 0);
    }

    function getGlobalDateBounds() {
        const mode = document.getElementById('dateFilter').value || 'ALL';
        if (mode === 'ALL') return null;

        const now = new Date();
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 0, 0, 0, 0);

        if (mode === 'SPECIFIC_DATE') {
            const val = document.getElementById('specificDateInput').value;
            const d = parseIsoLocal(val);
            if (!d) return null;
            const end = new Date(d);
            end.setHours(23, 59, 59, 999);
            return { start: d, end: end };
        }

        if (mode === 'THIS_WEEK') {
            const day = today.getDay();
            const diffToMon = (day === 0 ? -6 : 1 - day);
            const start = new Date(today);
            start.setDate(today.getDate() + diffToMon);
            const end = new Date(start);
            end.setDate(start.getDate() + 6);
            end.setHours(23, 59, 59, 999);
            return { start: start, end: end };
        }

        if (mode === 'THIS_MONTH') {
            const start = new Date(today.getFullYear(), today.getMonth(), 1, 0, 0, 0, 0);
            const end   = new Date(today.getFullYear(), today.getMonth() + 1, 0, 23, 59, 59, 999);
            return { start: start, end: end };
        }

        if (mode === 'THIS_YEAR') {
            const start = new Date(today.getFullYear(), 0, 1, 0, 0, 0, 0);
            const end   = new Date(today.getFullYear(), 11, 31, 23, 59, 59, 999);
            return { start: start, end: end };
        }

        if (mode === 'CUSTOM') {
            const s = parseIsoLocal(document.getElementById('customStartDate').value);
            const e = parseIsoLocal(document.getElementById('customEndDate').value);
            if (e) e.setHours(23, 59, 59, 999);
            if (!s && !e) return null;
            return { start: s, end: e };
        }

        return null;
    }

    function applyGlobalFilters() {
        const activeCat   = document.getElementById('categoryFilter').value || 'leave';
        const staffQuery  = (document.getElementById('staffSearchInput').value || '').trim().toLowerCase();
        const statusQuery = (document.getElementById('statusFilter').value || '').trim().toUpperCase();
        const bounds      = getGlobalDateBounds();

        const activeSection = document.getElementById('section-global-' + activeCat);
        if (!activeSection) return;

        let visibleCount = 0;
        activeSection.querySelectorAll('tbody tr.global-row').forEach(row => {
            const rowStaff  = (row.dataset.staff || '').toLowerCase();
            const rowStatus = (row.dataset.status || '').toUpperCase();
            const dStart    = parseIsoLocal(row.dataset.date);
            const dEnd      = parseIsoLocal(row.dataset.endDate) || dStart;

            const matchStaff = !staffQuery || rowStaff.includes(staffQuery);

            let matchStatus = true;
            if (statusQuery) {
                if (statusQuery === 'APPROVED') {
                    matchStatus = (rowStatus === 'APPROVED');
                } else if (statusQuery === 'COMPLETED') {
                    matchStatus = (rowStatus === 'COMPLETED');
                } else if (statusQuery === 'PENDING') {
                    matchStatus = rowStatus.includes('PENDING') || rowStatus === 'INCOMPLETE';
                } else {
                    matchStatus = (rowStatus === statusQuery);
                }
            }

            let matchDate = true;
            if (bounds) {
                if (!dStart) {
                    matchDate = false;
                } else {
                    const afterStart = !bounds.start || (dEnd >= bounds.start);
                    const beforeEnd  = !bounds.end   || (dStart <= bounds.end);
                    matchDate = afterStart && beforeEnd;
                }
            }

            const show = (matchStaff && matchStatus && matchDate);
            row.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        const countEl = document.getElementById('visibleRecordCount');
        if (countEl) countEl.textContent = visibleCount;

        const summaryEl = document.getElementById('activeFilterSummary');
        if (summaryEl) {
            summaryEl.textContent = 'Category: ' + (CATEGORY_LABELS[activeCat] || activeCat) +
                ' | Date Range: ' + getReadableDateFilterLabel() +
                ' | Staff: ' + (staffQuery ? document.getElementById('staffSearchInput').value.trim() : 'All');
        }
    }

    function getReadableDateFilterLabel() {
        const sel = document.getElementById('dateFilter');
        const mode = sel ? sel.value : 'ALL';
        if (mode === 'SPECIFIC_DATE') {
            const v = document.getElementById('specificDateInput').value;
            return v ? ('Specific Date (' + v + ')') : 'Specific Date';
        }
        if (mode === 'CUSTOM') {
            const s = document.getElementById('customStartDate').value || 'Start';
            const e = document.getElementById('customEndDate').value || 'End';
            return s + ' to ' + e;
        }
        return sel ? sel.options[sel.selectedIndex].text : 'All Dates';
    }

    function resetGlobalFilters() {
        document.getElementById('dateFilter').value = 'ALL';
        document.getElementById('specificDateInput').value = '';
        document.getElementById('customStartDate').value = '';
        document.getElementById('customEndDate').value = '';
        document.getElementById('staffSearchInput').value = '';
        document.getElementById('statusFilter').value = '';
        onDateFilterChange();
    }

    function formatReportTimestamp(dateObj) {
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const dd = String(dateObj.getDate()).padStart(2, '0');
        const mmm = months[dateObj.getMonth()];
        const yyyy = dateObj.getFullYear();
        return dd + '-' + mmm + '-' + yyyy;
    }

    // ── Task 3: Superadmin Global PDF Engine ─────────────────────────────────
    function exportGlobalReportPdf() {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            alert('PDF export library is still loading. Please try again in a moment.');
            return;
        }

        const activeCat   = document.getElementById('categoryFilter').value || 'leave';
        const catLabel    = CATEGORY_LABELS[activeCat] || activeCat.toUpperCase();
        const activeTable = document.getElementById('tbl-global-' + activeCat);
        if (!activeTable) {
            alert('No active category table found to export.');
            return;
        }

        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });

        // Extract headers
        const thElements = Array.from(activeTable.querySelectorAll('thead tr th'));
        const tableHeaders = thElements.map(th => (th.textContent || '').replace(/\s+/g, ' ').trim());

        // Extract visible filtered rows
        const visibleRows = [];
        const rowElements = Array.from(activeTable.querySelectorAll('tbody tr.global-row'));
        rowElements.forEach(tr => {
            if (tr.style.display === 'none') return;
            const tds = Array.from(tr.querySelectorAll('td'));
            const rowData = tds.map(td => {
                const clone = td.cloneNode(true);
                clone.querySelectorAll('.material-symbols-outlined').forEach(ic => ic.remove());
                let txt = (clone.innerText || clone.textContent || '').replace(/\s+/g, ' ').trim();
                txt = txt.replace(/apartment/gi, 'Office').replace(/\bOffice\s+Office\b/gi, 'Office');
                return txt;
            });
            visibleRows.push(rowData);
        });

        const now = new Date();
        const generatedDateStr = formatReportTimestamp(now);
        const dateRangeLabel   = getReadableDateFilterLabel();
        const staffVal         = (document.getElementById('staffSearchInput').value || '').trim() || 'All';
        const statusSel        = document.getElementById('statusFilter');
        const statusLabel      = (statusSel && statusSel.value) ? statusSel.options[statusSel.selectedIndex].text : 'All';

        const pageWidth  = doc.internal.pageSize.getWidth();
        const pageHeight = doc.internal.pageSize.getHeight();
        const marginX    = 14;

        // 1. Inject Base64 Glosev Logo at top left (14, 10, 40, 15)
        if (logoBase64 && logoBase64.startsWith('data:image/')) {
            try {
                doc.addImage(logoBase64, 'PNG', 14, 10, 40, 15);
            } catch (e) {
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(14);
                doc.setTextColor(31, 41, 55);
                doc.text('GLOSEV HRMS', marginX, 19);
            }
        } else {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(14);
            doc.setTextColor(31, 41, 55);
            doc.text('GLOSEV HRMS', marginX, 19);
        }

        // 2. Formal Title: "COMPANY-WIDE TRANSACTION REPORT: [Category Name]"
        const docTitle = 'COMPANY-WIDE TRANSACTION REPORT: ' + catLabel.toUpperCase();
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.setTextColor(31, 41, 55);
        doc.text(docTitle, pageWidth - marginX, 18, { align: 'right' });

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(107, 114, 128);
        doc.text('GLOSEV HRMS — Superadmin Global Audit Report', pageWidth - marginX, 23.5, { align: 'right' });

        // Header divider
        doc.setDrawColor(209, 213, 219);
        doc.setLineWidth(0.3);
        doc.line(marginX, 27.5, pageWidth - marginX, 27.5);

        // 3. Sub-header with applied filters
        const filterSubHeader = 'Date Range: ' + dateRangeLabel +
                                ' | Staff: ' + staffVal +
                                ' | Status: ' + statusLabel +
                                ' | Generated: ' + generatedDateStr +
                                ' | Records: ' + visibleRows.length;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(75, 85, 99);
        doc.text(filterSubHeader, marginX, 33);

        // 4. AutoTable with formal gray header styling (fillColor: [243, 244, 246])
        const tableBody = visibleRows.length > 0
            ? visibleRows
            : [[{ content: 'No matching records found for the applied filters.', colSpan: tableHeaders.length, styles: { halign: 'center', fontStyle: 'italic', textColor: [107, 114, 128] } }]];

        doc.autoTable({
            head: [tableHeaders],
            body: tableBody,
            startY: 37,
            margin: { left: marginX, right: marginX, bottom: 16 },
            theme: 'striped',
            headStyles: {
                fillColor: [243, 244, 246],
                textColor: [31, 41, 55],
                fontStyle: 'bold',
                fontSize: 9,
                cellPadding: 3,
                lineColor: [209, 213, 219],
                lineWidth: 0.2
            },
            bodyStyles: {
                fontSize: 8.5,
                textColor: [55, 65, 81],
                cellPadding: 2.8
            },
            alternateRowStyles: {
                fillColor: [249, 250, 251]
            },
            styles: {
                overflow: 'linebreak',
                lineColor: [229, 231, 235],
                lineWidth: 0.15
            },
            didParseCell: function(data) {
                if (data.cell.raw && data.cell.raw.toString().toLowerCase().includes('late')) {
                    data.cell.styles.fillColor = [254, 226, 226];
                    data.cell.styles.textColor = [185, 28, 28];
                    data.cell.styles.fontStyle = 'bold';
                }
            }
        });

        // 5. Footer page numbers
        const totalPages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= totalPages; i++) {
            doc.setPage(i);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(107, 114, 128);
            doc.text('Page ' + i + ' of ' + totalPages, pageWidth / 2, pageHeight - 8, { align: 'center' });
        }

        doc.save('Glosev_Global_Report_' + catLabel + '_' + generatedDateStr + '.pdf');
    }

    // Initialize on load
    document.addEventListener('DOMContentLoaded', function() {
        onDateFilterChange();
        onCategoryChange();
    });
</script>
@endpush
