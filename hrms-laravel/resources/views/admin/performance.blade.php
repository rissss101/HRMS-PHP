{{-- Replaces: hrms-java/HRMS/web/admin/performance_dashboard.jsp --}}
@extends($staffShell ? 'layouts.app' : 'layouts.admin')

@push('head')
<!-- Chart.js (lightweight charting library) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<!-- jsPDF & AutoTable for Branded Executive PDF Reporting -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
@endpush

@section('content')
<div id="performanceMain">

        <!-- Header / Breadcrumbs (strictly "Summary") & PDF Export Action -->
        <div class="mb-5 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1">Summary</p>
                <h1 class="text-xl font-bold text-gray-900 tracking-tight leading-tight">Summary</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Compare employee trends over time across individual HR modules. Select a department, module category, and staff members to plot.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span id="periodBadge" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-800 border border-gray-200 shadow-2xs">
                    <span class="material-symbols-outlined text-[15px] text-gray-600">calendar_month</span>
                    <span id="periodBadgeText">{{ $period['label'] }}</span>
                </span>
                <!-- Task 2: Export to PDF Button -->
                <button type="button" id="exportPdfBtn" onclick="exportSummaryToPDF()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-gray-800 text-xs font-semibold shadow-xs transition-colors cursor-pointer"
                        title="Download formal executive PDF summary report">
                    <span class="material-symbols-outlined text-[16px] text-gray-700">picture_as_pdf</span>
                    Export to PDF
                </button>
            </div>
        </div>

        <!-- ══════════ Filter Control Bar ══════════ -->
        <section class="bg-white border border-gray-200 rounded-2xl shadow-sm p-4 mb-5" aria-label="Report filters">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <!-- 1. Category / Module Dropdown -->
                <div class="flex flex-col gap-1">
                    <label for="categorySelect" class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px] text-primary">category</span>
                        Module Category
                    </label>
                    <select id="categorySelect"
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 font-medium focus:border-primary focus:ring-2 focus:ring-primary/10 cursor-pointer">
                        <option value="CLAIMS" selected>Claims Approved</option>
                        <option value="ATTENDANCE_OT">Attendance (OT)</option>
                        <option value="ATTENDANCE_LATES">Attendance (Lates)</option>
                        <option value="LEAVES">Leaves Taken</option>
                        <option value="ACTIVITIES">Activities</option>
                        <option value="CASH_ADVANCES">Cash Advances Requested</option>
                        <option value="INCOMPLETE_ADVANCES">Missing Receipts / Incomplete Advances</option>
                        <option value="MEDICAL_CLAIMS">Medical Claims</option>
                        <option value="ACCOMMODATION_MILEAGE">Accommodation/Mileage Claims</option>
                        <option value="UNPLANNED_LEAVES">Unplanned Leaves</option>
                    </select>
                </div>

                <!-- 2. Filter By Dropdown -->
                <div class="flex flex-col gap-1">
                    <label for="filterType" class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px] text-primary">tune</span>
                        Filter By
                    </label>
                    <select id="filterType"
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 font-medium focus:border-primary focus:ring-2 focus:ring-primary/10 cursor-pointer">
                        <option value="QUARTERLY" selected>Quarterly (Default)</option>
                        <option value="YEARLY">Yearly</option>
                        <option value="MONTHLY">Monthly</option>
                    </select>
                </div>

                <!-- 3. Dynamic Period Dropdown -->
                <div class="flex flex-col gap-1">
                    <label for="dateTarget" class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px] text-primary">date_range</span>
                        Time Period
                    </label>
                    <select id="dateTarget"
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 font-medium focus:border-primary focus:ring-2 focus:ring-primary/10 cursor-pointer">
                    </select>
                </div>

                <!-- 4. Action Button -->
                <div class="flex items-end">
                    <button type="button" id="generateBtn"
                            class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-primary hover:bg-red-700 text-white rounded-lg text-sm font-semibold shadow-sm transition-colors cursor-pointer disabled:opacity-60">
                        <span class="material-symbols-outlined text-[18px]" id="generateIcon">refresh</span>
                        Generate Graph
                    </button>
                </div>
            </div>

            <!-- Two-Tier Department & Staff Filter -->
            <div class="mt-4 pt-3 border-t border-gray-100">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-2.5">
                    <!-- Two-Tier Tier 1: Department Dropdown -->
                    <div class="flex items-center gap-2">
                        <label for="departmentSelect" class="text-xs font-bold uppercase tracking-wider text-gray-700 flex items-center gap-1">
                            <span class="material-symbols-outlined text-[16px] text-primary">domain</span>
                            Department:
                        </label>
                        <select id="departmentSelect"
                                class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-1.5 text-xs text-gray-800 font-medium focus:border-primary focus:ring-2 focus:ring-primary/10 cursor-pointer">
                            <option value="ALL" selected>All Departments</option>
                            <option value="4">Technical (IT Department)</option>
                            <option value="1">HR Department</option>
                            <option value="6">Management</option>
                            <option value="2">Finance Department</option>
                            <option value="3">Sales Department</option>
                            <option value="5">Administration</option>
                        </select>
                    </div>

                    <!-- Two-Tier Tier 2 Header: Shortcuts & Counter -->
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-700 flex items-center gap-1">
                            <span class="material-symbols-outlined text-[15px] text-primary">group</span>
                            Staff:
                        </span>
                        <span id="selectedStaffCount" class="text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-800 border border-gray-200">
                            Loading staff...
                        </span>
                        <span class="text-gray-300">|</span>
                        <button type="button" id="btnSelectAllStaff" class="text-xs font-semibold text-primary hover:underline cursor-pointer">
                            Select All
                        </button>
                        <span class="text-gray-300">|</span>
                        <button type="button" id="btnClearStaff" class="text-xs font-semibold text-gray-500 hover:underline cursor-pointer">
                            Clear All
                        </button>
                    </div>
                </div>

                <!-- Two-Tier Tier 2: Checkbox Pills Container -->
                <div id="staffPillsContainer" class="flex flex-wrap gap-2 pt-1">
                    <span class="text-xs text-gray-400 italic">Loading active employee roster...</span>
                </div>
            </div>
        </section>

        <!-- ══════════ Task 1: De-Colorized Metric Summary Cards (Normalized to text-gray-900) ══════════ -->
        <section class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-5" aria-label="Selected staff totals">
            <div class="bg-white border border-gray-200 rounded-xl p-3.5 shadow-sm transition-all hover:border-gray-300">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Total OT Hours</p>
                    <span class="material-symbols-outlined text-gray-600 text-[18px]">more_time</span>
                </div>
                <p id="kpiOt" class="text-xl font-extrabold text-gray-900 mt-1">0.0 h</p>
                <p class="text-[10px] text-gray-400 mt-0.5">Selected staff sum</p>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-3.5 shadow-sm transition-all hover:border-gray-300">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Late Punch-ins</p>
                    <span class="material-symbols-outlined text-gray-600 text-[18px]">alarm_off</span>
                </div>
                <p id="kpiLates" class="text-xl font-extrabold text-gray-900 mt-1">0</p>
                <p class="text-[10px] text-gray-400 mt-0.5">Selected staff sum</p>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-3.5 shadow-sm transition-all hover:border-gray-300">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Leaves Taken</p>
                    <span class="material-symbols-outlined text-gray-600 text-[18px]">event_busy</span>
                </div>
                <p id="kpiLeaves" class="text-xl font-extrabold text-gray-900 mt-1">0</p>
                <p id="kpiLeaveDays" class="text-[10px] text-gray-500 mt-0.5">0.0 total days</p>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-3.5 shadow-sm transition-all hover:border-gray-300">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Claims Approved</p>
                    <span class="material-symbols-outlined text-gray-600 text-[18px]">payments</span>
                </div>
                <p id="kpiClaims" class="text-xl font-extrabold text-gray-900 mt-1">0</p>
                <p id="kpiClaimAmt" class="text-[11px] font-bold text-gray-900 mt-0.5">RM 0.00</p>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-3.5 shadow-sm col-span-2 lg:col-span-1 transition-all hover:border-gray-300">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Activities</p>
                    <span class="material-symbols-outlined text-gray-600 text-[18px]">hiking</span>
                </div>
                <p id="kpiActs" class="text-xl font-extrabold text-gray-900 mt-1">0</p>
                <p class="text-[10px] text-gray-400 mt-0.5">Fieldwork &amp; support</p>
            </div>
        </section>

        <!-- ══════════ Interactive Time-Series Line Chart ══════════ -->
        <section class="bg-white border border-gray-200 rounded-2xl shadow-sm p-4 mb-5" aria-labelledby="chartTitle">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 border-b border-gray-100 gap-2 mb-3">
                <div>
                    <h2 id="chartTitle" class="text-sm font-bold text-gray-900 flex items-center gap-1.5">
                        <span class="material-symbols-outlined icon-filled text-primary text-[18px]">show_chart</span>
                        <span id="chartHeadingText">Claims Approved — Year 2026</span>
                    </h2>
                    <p id="chartSubText" class="text-xs text-gray-500 mt-0.5">
                        X-Axis: Chronological Time &middot; Y-Axis: Amount (RM) &middot; Plotted lines: Selected employees
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span id="chartUnitBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-gray-100 text-gray-800 border border-gray-200">
                        RM
                    </span>
                    <span id="chartStaffBadge" class="text-xs text-gray-500"></span>
                </div>
            </div>

            <div id="chartState" class="hidden py-16 text-center text-sm text-gray-500"></div>

            <!-- Chart Box -->
            <div id="chartScroll" class="w-full">
                <div id="chartBox" class="relative" style="height: 440px; width: 100%;">
                    <canvas id="performanceChart" aria-label="Staff performance time-series line chart" role="img"></canvas>
                </div>
            </div>
        </section>

        <!-- ══════════ Bar Chart (added on request): each selected employee's total for the filtered period, highest first ══════════ -->
        <section id="barChartSection" class="bg-white border border-gray-200 rounded-2xl shadow-sm p-4 mb-5" aria-labelledby="barChartTitle">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 border-b border-gray-100 gap-2 mb-3">
                <div>
                    <h2 id="barChartTitle" class="text-sm font-bold text-gray-900 flex items-center gap-1.5">
                        <span class="material-symbols-outlined icon-filled text-primary text-[18px]">bar_chart</span>
                        <span id="barChartHeadingText">Claims Approved — Year 2026</span>
                    </h2>
                    <p id="barChartSubText" class="text-xs text-gray-500 mt-0.5">
                        X-Axis: Employees &middot; Y-Axis: Total for the selected period &middot; Highest first
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span id="barChartTop" class="hidden inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-50 text-primary border border-red-200">
                        <span class="material-symbols-outlined icon-filled text-[14px]">emoji_events</span>
                        <span id="barChartTopText"></span>
                    </span>
                    <span id="barChartUnitBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-gray-100 text-gray-800 border border-gray-200">
                        RM
                    </span>
                </div>
            </div>

            <div id="barChartState" class="hidden py-16 text-center text-sm text-gray-500"></div>

            <div id="barChartScroll" class="w-full">
                <div id="barChartBox" class="relative" style="height: 440px; width: 100%;">
                    <canvas id="performanceBarChart" aria-label="Staff performance bar chart" role="img"></canvas>
                </div>
            </div>
        </section>

        <!-- ══════════ Task 1: De-Colorized Supporting Data Table (Strict text-gray-900) ══════════ -->
        <section class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden" aria-labelledby="tableTitle">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <h2 id="tableTitle" class="text-sm font-bold text-gray-900 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-gray-500 text-[18px]">table_rows</span>
                    Performance Breakdown for Selected Employees
                </h2>
                <span id="tableCount" class="text-[11px] text-gray-500"></span>
            </div>
            <div class="overflow-x-auto">
                <table id="performanceTable" class="min-w-full text-sm m-cards">
                    <thead class="bg-gray-50 text-[11px] uppercase tracking-wider text-gray-500 border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-2.5 text-left font-semibold text-gray-900" data-m="hide">#</th>
                            <th class="px-4 py-2.5 text-left font-semibold text-gray-900">Employee</th>
                            <th class="px-4 py-2.5 text-left font-semibold text-gray-900">Department</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">OT Hours</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">Lates</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">Days Logged</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">Leaves (Days)</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">Claims</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">Claim Amount (RM)</th>
                            <th class="px-4 py-2.5 text-right font-semibold text-gray-900">Activities</th>
                        </tr>
                    </thead>
                    <tbody id="perfTableBody" class="divide-y divide-gray-100">
                        <tr><td colspan="10" class="px-4 py-8 text-center text-gray-400">Loading…</td></tr>
                    </tbody>
                    <tfoot id="perfTableFoot" class="bg-gray-50 font-semibold text-gray-900 border-t border-gray-200"></tfoot>
                </table>
            </div>
        </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    var CONTEXT = '{{ url('/') }}';
    var API_URL = CONTEXT + '/api/admin/performance';
    var STAFF_BY_DEPT_URL = CONTEXT + '/api/staffByDept';
    var CURRENT_YEAR = {{ now()->year }};
    var CURRENT_MONTH = {{ now()->month }};               // 1..12
    var CURRENT_QUARTER = Math.floor((CURRENT_MONTH - 1) / 3) + 1;
    var DEFAULT_FILTER = 'QUARTERLY';       // QUARTERLY
    var DEFAULT_TARGET = '{{ $period['target'] }}';       // e.g. 2026-Q4
    var DEFAULT_CATEGORY = 'CLAIMS';       // CLAIMS
    var MONTH_NAMES = ['January','February','March','April','May','June','July','August','September','October','November','December'];

    // High-contrast readable color palette for lines & pills (color exclusively reserved for chart lines)
    var PALETTE = [
        '#2563eb', // Royal Blue
        '#dc2626', // Crimson Red
        '#16a34a', // Forest Green
        '#d97706', // Amber / Gold
        '#9333ea', // Vibrant Purple
        '#0891b2', // Cyan
        '#e11d48', // Rose
        '#4f46e5', // Indigo
        '#059669', // Emerald
        '#ea580c', // Orange
        '#7c3aed', // Violet
        '#db2777'  // Pink
    ];

    var categorySelectEl = document.getElementById('categorySelect');
    var filterTypeEl = document.getElementById('filterType');
    var dateTargetEl = document.getElementById('dateTarget');
    var generateBtn = document.getElementById('generateBtn');
    var generateIcon = document.getElementById('generateIcon');
    var departmentSelectEl = document.getElementById('departmentSelect');
    var staffPillsContainer = document.getElementById('staffPillsContainer');
    var selectedStaffCountEl = document.getElementById('selectedStaffCount');
    var btnSelectAllStaff = document.getElementById('btnSelectAllStaff');
    var btnClearStaff = document.getElementById('btnClearStaff');

    var performanceChart = null; // active Chart.js instance
    var performanceBarChart = null; // the bar chart below it (added on request): same datasets, drawn as bars
    var lastApiResponse = null;  // raw payload from server
    var selectedStaffIds = new Set(); // set of userIds currently selected
    var inflight = null;

    // ── Secondary dropdown population (Quarterly / Monthly / Yearly) ──────────
    function populatePeriods(type, selectValue) {
        var opts = [];
        var y, m, q;
        if (type === 'MONTHLY') {
            for (y = CURRENT_YEAR; y >= CURRENT_YEAR - 1; y--) {
                for (m = (y === CURRENT_YEAR ? CURRENT_MONTH : 12); m >= 1; m--) {
                    opts.push({ v: y + '-' + (m < 10 ? '0' + m : m), t: MONTH_NAMES[m - 1] + ' ' + y });
                }
            }
        } else if (type === 'QUARTERLY') {
            for (y = CURRENT_YEAR; y >= CURRENT_YEAR - 2; y--) {
                for (q = (y === CURRENT_YEAR ? CURRENT_QUARTER : 4); q >= 1; q--) {
                    opts.push({ v: y + '-Q' + q, t: 'Q' + q + ' ' + y });
                }
            }
        } else {
            for (y = CURRENT_YEAR; y >= CURRENT_YEAR - 4; y--) {
                opts.push({ v: String(y), t: 'Year ' + y });
            }
        }
        dateTargetEl.innerHTML = '';
        opts.forEach(function (o) {
            var el = document.createElement('option');
            el.value = o.v; el.textContent = o.t;
            dateTargetEl.appendChild(el);
        });
        dateTargetEl.value = (selectValue && opts.some(function (o) { return o.v === selectValue; })) ? selectValue : opts[0].v;
    }

    // ── Staff Pills Management ───────────────────────────────────────────────
    function renderStaffPills(staffList) {
        if (!staffList || staffList.length === 0) {
            staffPillsContainer.innerHTML = '<span class="text-xs text-gray-400 italic">No employees found in this department.</span>';
            selectedStaffCountEl.textContent = '0 selected';
            return;
        }

        // Initialize default selection: if first time, select all
        if (selectedStaffIds.size === 0) {
            staffList.forEach(function (emp) {
                selectedStaffIds.add(emp.id);
            });
        }

        staffPillsContainer.innerHTML = '';
        staffList.forEach(function (emp, idx) {
            var color = PALETTE[idx % PALETTE.length];
            var isSelected = selectedStaffIds.has(emp.id);

            var pill = document.createElement('label');
            pill.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs cursor-pointer select-none transition-all shadow-2xs '
                + (isSelected 
                    ? 'bg-gray-100 border-gray-400 text-gray-900 font-semibold' 
                    : 'bg-white border-gray-200 text-gray-600 hover:border-gray-300');

            var checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.value = emp.id;
            checkbox.checked = isSelected;
            checkbox.className = 'w-3.5 h-3.5 rounded border-gray-300 text-primary focus:ring-primary cursor-pointer';

            var dot = document.createElement('span');
            dot.className = 'w-2 h-2 rounded-full inline-block';
            dot.style.backgroundColor = color;

            var labelSpan = document.createElement('span');
            labelSpan.textContent = emp.name + ' (' + emp.department + ')';

            checkbox.addEventListener('change', function () {
                if (checkbox.checked) {
                    selectedStaffIds.add(emp.id);
                    pill.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs cursor-pointer select-none transition-all shadow-2xs bg-gray-100 border-gray-400 text-gray-900 font-semibold';
                } else {
                    selectedStaffIds.delete(emp.id);
                    pill.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs cursor-pointer select-none transition-all shadow-2xs bg-white border-gray-200 text-gray-600 hover:border-gray-300';
                }
                updateUIForSelectedStaff();
            });

            pill.appendChild(checkbox);
            pill.appendChild(dot);
            pill.appendChild(labelSpan);
            staffPillsContainer.appendChild(pill);
        });

        updateSelectedStaffCountText();
    }

    function updateSelectedStaffCountText() {
        var pills = staffPillsContainer.querySelectorAll('input[type="checkbox"]');
        var total = pills.length;
        var checkedCount = 0;
        pills.forEach(function (cb) { if (cb.checked) checkedCount++; });
        selectedStaffCountEl.textContent = checkedCount + ' of ' + total + ' selected';
    }

    btnSelectAllStaff.addEventListener('click', function () {
        var pills = staffPillsContainer.querySelectorAll('input[type="checkbox"]');
        pills.forEach(function (cb) {
            selectedStaffIds.add(Number(cb.value));
        });
        syncCheckboxStates();
        updateUIForSelectedStaff();
    });

    btnClearStaff.addEventListener('click', function () {
        var pills = staffPillsContainer.querySelectorAll('input[type="checkbox"]');
        pills.forEach(function (cb) {
            selectedStaffIds.delete(Number(cb.value));
        });
        syncCheckboxStates();
        updateUIForSelectedStaff();
    });

    function syncCheckboxStates() {
        var inputs = staffPillsContainer.querySelectorAll('input[type="checkbox"]');
        inputs.forEach(function (cb) {
            var id = Number(cb.value);
            cb.checked = selectedStaffIds.has(id);
            var pill = cb.parentElement;
            if (cb.checked) {
                pill.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs cursor-pointer select-none transition-all shadow-2xs bg-gray-100 border-gray-400 text-gray-900 font-semibold';
            } else {
                pill.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs cursor-pointer select-none transition-all shadow-2xs bg-white border-gray-200 text-gray-600 hover:border-gray-300';
            }
        });
        updateSelectedStaffCountText();
    }

    // ── Two-Tier Department Selection (AJAX) ─────────────────────────────────
    function fetchStaffByDepartment(deptId) {
        staffPillsContainer.innerHTML = '<span class="text-xs text-gray-400 italic">Filtering staff by department...</span>';
        selectedStaffCountEl.textContent = 'Updating...';

        var url = STAFF_BY_DEPT_URL + '?departmentId=' + encodeURIComponent(deptId || 'ALL') + '&_t=' + Date.now();
        fetch(url, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (res) { return res.json(); })
            .then(function (staffList) {
                if (!Array.isArray(staffList)) throw new Error('Invalid staff list returned');
                selectedStaffIds.clear();
                staffList.forEach(function (emp) {
                    selectedStaffIds.add(emp.id);
                });
                renderStaffPills(staffList);
                updateUIForSelectedStaff();
            })
            .catch(function (err) {
                console.error('Error fetching staff by dept:', err);
                staffPillsContainer.innerHTML = '<span class="text-xs text-red-500">Failed to load department staff.</span>';
            });
    }

    if (departmentSelectEl) {
        departmentSelectEl.addEventListener('change', function () {
            fetchStaffByDepartment(departmentSelectEl.value);
        });
    }

    // ── AJAX Fetch Performance Data ──────────────────────────────────────────
    function loadData() {
        var ft = filterTypeEl.value;
        var dt = dateTargetEl.value;
        var cat = categorySelectEl.value;

        if (inflight) inflight.abort();
        inflight = (typeof AbortController !== 'undefined') ? new AbortController() : null;

        setLoading(true);
        var url = API_URL + '?filterType=' + encodeURIComponent(ft)
            + '&dateTarget=' + encodeURIComponent(dt)
            + '&category=' + encodeURIComponent(cat)
            + '&_t=' + Date.now();

        fetch(url, { headers: { 'Accept': 'application/json' }, cache: 'no-store', signal: inflight ? inflight.signal : undefined })
            .then(function (res) {
                return res.json().then(function (d) { return { ok: res.ok, status: res.status, data: d }; });
            })
            .then(function (r) {
                if (!r.ok || r.data.error) throw new Error(r.data.error || ('HTTP ' + r.status));
                lastApiResponse = r.data;

                var currentDept = departmentSelectEl ? departmentSelectEl.value : 'ALL';
                if (currentDept && currentDept !== 'ALL') {
                    var filtered = (lastApiResponse.allEmployees || []).filter(function(e) {
                        return String(e.departmentId) === currentDept || e.department === currentDept;
                    });
                    renderStaffPills(filtered);
                } else {
                    renderStaffPills(lastApiResponse.allEmployees);
                }
                updateUIForSelectedStaff();
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                showChartState('Could not load performance data: ' + (err.message || 'Network error'), true);
                document.getElementById('perfTableBody').innerHTML =
                    '<tr><td colspan="10" class="px-4 py-8 text-center text-red-500">Failed to load data.</td></tr>';
                document.getElementById('perfTableFoot').innerHTML = '';
            })
            .finally(function () { setLoading(false); });
    }

    function setLoading(on) {
        generateBtn.disabled = on;
        generateIcon.textContent = on ? 'progress_activity' : 'refresh';
        generateIcon.classList.toggle('animate-spin', on);
    }

    // ── Task 1: Dynamic UI Refresh (Numbers normalized to black/text-gray-900) ──
    function updateUIForSelectedStaff() {
        if (!lastApiResponse) return;
        updateSelectedStaffCountText();

        var d = lastApiResponse;
        document.getElementById('periodBadgeText').textContent = d.periodLabel;
        document.getElementById('chartHeadingText').textContent = d.categoryLabel + ' — ' + d.periodLabel;
        document.getElementById('chartSubText').textContent = 'X-Axis: ' + (d.filterType === 'YEARLY' ? 'Months (Jan-Dec)' : 'Time Intervals')
            + ' · Y-Axis: ' + d.categoryLabel + ' (' + d.unit + ') · ' + selectedStaffIds.size + ' employees selected';
        document.getElementById('chartUnitBadge').textContent = d.unit;
        document.getElementById('barChartHeadingText').textContent = 'Total ' + d.categoryLabel + ' by Employee — ' + d.periodLabel;
        document.getElementById('barChartSubText').textContent = 'X-Axis: Employees · Y-Axis: Total ' + d.categoryLabel + ' (' + d.unit + ') for '
            + d.periodLabel + ' · Highest first';
        document.getElementById('barChartUnitBadge').textContent = d.unit;

        // Recalculate KPI cards for selected staff members only
        var selectedSummaries = [];
        var totOt = 0, totLates = 0, totLeaves = 0, totLeaveDays = 0, totClaims = 0, totClaimAmt = 0, totActs = 0;

        if (d.employeeSummaries) {
            d.employeeSummaries.forEach(function (es) {
                if (selectedStaffIds.has(es.userId)) {
                    selectedSummaries.push(es);
                    totOt += Number(es.ot) || 0;
                    totLates += Number(es.lates) || 0;
                    totLeaves += Number(es.leaves) || 0;
                    totLeaveDays += Number(es.leaveDays) || 0;
                    totClaims += Number(es.claims) || 0;
                    totClaimAmt += Number(es.claimAmount) || 0;
                    totActs += Number(es.activities) || 0;
                }
            });
        }

        // All KPI metrics strictly normalized to dark black/grey text
        document.getElementById('kpiOt').textContent = totOt.toFixed(1) + ' h';
        document.getElementById('kpiLates').textContent = totLates;
        document.getElementById('kpiLeaves').textContent = totLeaves;
        document.getElementById('kpiLeaveDays').textContent = totLeaveDays.toFixed(1) + ' total days';
        document.getElementById('kpiClaims').textContent = totClaims;
        document.getElementById('kpiClaimAmt').textContent = 'RM ' + totClaimAmt.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('kpiActs').textContent = totActs;

        // Draw Line Chart with straight lines (tension: 0) — color exclusively on chart lines
        var selectedDatasets = [];
        if (d.datasets) {
            var colorIdx = 0;
            d.datasets.forEach(function (ds) {
                if (selectedStaffIds.has(ds.userId)) {
                    var color = PALETTE[colorIdx % PALETTE.length];
                    colorIdx++;
                    selectedDatasets.push({
                        label: ds.label,
                        data: ds.data,
                        userId: ds.userId,
                        department: ds.department,
                        total: ds.total,   // the server's total for the period (PerformanceService::aggregate), used by the bar chart
                        borderColor: color,
                        backgroundColor: color,
                        tension: 0,
                        fill: false,
                        pointRadius: 4,
                        pointHoverRadius: 7,
                        pointBackgroundColor: color,
                        pointBorderColor: '#fff',
                        pointBorderWidth: 1.5,
                        borderWidth: 2.5
                    });
                }
            });
        }

        renderLineChart(d.labels, selectedDatasets, d.categoryLabel, d.unit, d.periodLabel);
        renderBarChart(d.labels, selectedDatasets, d.categoryLabel, d.unit, d.periodLabel);
        renderTable(selectedSummaries);
    }

    // ── Chart.js Line Chart Rendering ─────────────────────────────────────────
    function renderLineChart(labels, datasets, categoryLabel, unit, periodLabel) {
        if (performanceChart) {
            performanceChart.destroy();
            performanceChart = null;
        }

        if (datasets.length === 0) {
            showChartState('No staff members selected. Check one or more employee pills above to display the charts.', false);
            return;
        }
        if (typeof Chart === 'undefined') {
            showChartState('Chart library failed to load — the data table below still shows all figures.', true);
            return;
        }
        hideChartState();

        var ctx = document.getElementById('performanceChart').getContext('2d');

        performanceChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            padding: 14,
                            font: { size: 12, weight: '500' }
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(15, 23, 42, 0.95)',
                        titleFont: { size: 12, weight: 'bold' },
                        bodyFont: { size: 12 },
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            title: function(items) {
                                return items.length > 0 ? items[0].label + ' (' + periodLabel + ')' : '';
                            },
                            label: function(context) {
                                var val = context.parsed.y;
                                var formatted = (unit === 'RM') 
                                    ? 'RM ' + Number(val).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                    : (unit === 'Hours') 
                                        ? Number(val).toFixed(1) + ' hrs'
                                        : val + ' ' + unit;
                                return ' ' + context.dataset.label + ': ' + formatted;
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Time Period (' + periodLabel + ')',
                            font: { size: 11, weight: '600' },
                            color: '#64748b'
                        },
                        grid: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: categoryLabel + ' (' + unit + ')',
                            font: { size: 11, weight: '600' },
                            color: '#64748b'
                        },
                        grid: { color: '#f1f5f9' },
                        ticks: {
                            callback: function(val) {
                                return (unit === 'RM') ? 'RM ' + val : val;
                            }
                        }
                    }
                }
            }
        });

        // Critical Guardrail: expose chart reference for toBase64Image()
        window.myLineChart = performanceChart;
    }

    function showChartState(msg, isError) {
        // Both charts show the same message: they draw the same data.
        ['chartState', 'barChartState'].forEach(function (id) {
            var s = document.getElementById(id);
            s.textContent = msg;
            s.className = 'py-16 text-center text-sm ' + (isError ? 'text-red-500' : 'text-gray-500');
        });
        document.getElementById('chartScroll').classList.add('hidden');
        document.getElementById('barChartScroll').classList.add('hidden');
        if (performanceChart) { performanceChart.destroy(); performanceChart = null; }
        if (performanceBarChart) { performanceBarChart.destroy(); performanceBarChart = null; }
        window.myLineChart = null;
    }
    function hideChartState() {
        document.getElementById('chartState').className = 'hidden';
        document.getElementById('barChartState').className = 'hidden';
        document.getElementById('chartScroll').classList.remove('hidden');
        document.getElementById('barChartScroll').classList.remove('hidden');
    }

    function formatChartValue(val, unit) {
        return (unit === 'RM')
            ? 'RM ' + Number(val).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : (unit === 'Hours') ? Number(val).toFixed(1) + ' hrs' : val + ' ' + unit;
    }

    // ── Chart.js Bar Chart (added on request): one bar per employee with their total for the whole filtered period,
    //    highest first, so the admin sees at once who is highest. The total is the server's (dataset "total": the sum of
    //    the same per-slot sums/counts the line chart plots). Same colour per person as the line chart.
    function renderBarChart(labels, lineDatasets, categoryLabel, unit, periodLabel) {
        if (performanceBarChart) {
            performanceBarChart.destroy();
            performanceBarChart = null;
        }
        var top = document.getElementById('barChartTop');
        top.classList.add('hidden');
        // renderLineChart has already shown the "nothing selected" or "library failed" message for both charts.
        if (lineDatasets.length === 0 || typeof Chart === 'undefined') return;

        var rows = lineDatasets.map(function (ds, i) {
            var total = (typeof ds.total === "number") ? ds.total
                : (ds.data || []).reduce(function (sum, v) { return sum + (Number(v) || 0); }, 0);
            return { name: ds.label, base: ds.label, extra: '', total: Math.round(total * 100) / 100, color: ds.borderColor, order: i,
                     department: ds.department, userId: ds.userId };
        });
        rows.sort(function (a, b) { return (b.total - a.total) || (a.order - b.order); });
        // Two people with the same name get their department, like the staff pills above (and their ID if that is the same too).
        // The extra part goes on a second line under the name on the X-axis.
        [function (r) { return '(' + (r.department || '-') + ')'; }, function (r) { return '#' + r.userId; }].forEach(function (extra) {
            var seen = {};
            rows.forEach(function (r) { seen[r.name] = (seen[r.name] || 0) + 1; });
            rows.forEach(function (r) {
                if (seen[r.name] > 1) { r.name += ' ' + extra(r); r.extra = (r.extra ? r.extra + ' ' : '') + extra(r); }
            });
        });

        if (rows[0].total > 0) {
            var leaders = rows.filter(function (r) { return r.total === rows[0].total; });
            document.getElementById('barChartTopText').textContent = 'Highest: '
                + leaders.map(function (r) { return r.name; }).join(', ') + ' · ' + formatChartValue(rows[0].total, unit);
            top.classList.remove('hidden');
        }

        var barConfig = {
            type: 'bar',
            data: {
                labels: rows.map(function (r) { return r.extra ? [r.base, r.extra] : r.name; }),
                datasets: [{
                    label: 'Total ' + categoryLabel,
                    data: rows.map(function (r) { return r.total; }),
                    backgroundColor: rows.map(function (r) { return r.color; }),   // same colour as the person's line
                    hoverBackgroundColor: rows.map(function (r) { return r.color; }),
                    borderRadius: { topLeft: 4, topRight: 4 },
                    borderSkipped: 'bottom',
                    maxBarThickness: 56,
                    categoryPercentage: 0.8,
                    barPercentage: 0.9
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },   // the names are on the X-axis
                    tooltip: {
                        backgroundColor: 'rgba(15, 23, 42, 0.95)',
                        titleFont: { size: 12, weight: 'bold' },
                        bodyFont: { size: 12 },
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            title: function (items) { return items.length > 0 ? rows[items[0].dataIndex].name : ''; },
                            label: function (context) {
                                return ' Total ' + categoryLabel + ' (' + periodLabel + '): ' + formatChartValue(context.parsed.y, unit);
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        title: { display: true, text: 'Employees', font: { size: 11, weight: '600' }, color: '#64748b' },
                        grid: { display: false },
                        ticks: { autoSkip: false, maxRotation: 45, minRotation: 0 }
                    },
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Total ' + categoryLabel + ' (' + unit + ')', font: { size: 11, weight: '600' }, color: '#64748b' },
                        grid: { color: '#f1f5f9' },
                        // counts (lates, leaves, activities, advances) step in whole numbers; RM and hours keep decimals
                        ticks: { precision: (unit === 'RM' || unit === 'Hours') ? undefined : 0,
                                 callback: function (val) { return (unit === 'RM') ? 'RM ' + val : val; } }
                    }
                }
            }
        };
        // Phones only (new on request, 29 Dec 2026): bars drawn sideways, so the names sit in a column on the left instead of
        // overlapping under the chart; the box grows with the number of people. The desktop chart above is unchanged.
        var barBox = document.getElementById('barChartBox');
        if (window.matchMedia && window.matchMedia('(max-width: 767px)').matches) {
            var ds = barConfig.data.datasets[0], sc = barConfig.options.scales;
            barConfig.options.indexAxis = 'y';
            ds.borderRadius = { topRight: 4, bottomRight: 4 };
            ds.borderSkipped = 'left';
            ds.maxBarThickness = 28;
            barConfig.options.scales = {
                y: { grid: { display: false }, ticks: { autoSkip: false, font: { size: 11 } } },
                x: { beginAtZero: true, position: 'top', title: sc.y.title, grid: sc.y.grid, ticks: sc.y.ticks }
            };
            barConfig.options.plugins.tooltip.callbacks.label = function (context) {
                return ' Total ' + categoryLabel + ' (' + periodLabel + '): ' + formatChartValue(context.parsed.x, unit);
            };
            barBox.style.height = Math.max(240, rows.length * 44 + 80) + 'px';
        }
        performanceBarChart = new Chart(document.getElementById('performanceBarChart').getContext('2d'), barConfig);
    }

    // ── Task 1: Supporting Data Table (Normalized to dark text-gray-900) ──────
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) { return Number(n).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    function renderTable(rows) {
        var body = document.getElementById('perfTableBody');
        var foot = document.getElementById('perfTableFoot');
        document.getElementById('tableCount').textContent = rows.length + ' selected employee' + (rows.length === 1 ? '' : 's');

        if (rows.length === 0) {
            body.innerHTML = '<tr><td colspan="10" class="px-4 py-8 text-center text-gray-400">No staff members selected.</td></tr>';
            foot.innerHTML = '';
            return;
        }

        var t = { ot: 0, lates: 0, days: 0, leaves: 0, leaveDays: 0, claims: 0, amt: 0, acts: 0 };
        var html = '';
        rows.forEach(function (e, i) {
            t.ot += Number(e.ot) || 0;
            t.lates += Number(e.lates) || 0;
            t.days += Number(e.daysLogged) || 0;
            t.leaves += Number(e.leaves) || 0;
            t.leaveDays += Number(e.leaveDays) || 0;
            t.claims += Number(e.claims) || 0;
            t.amt += Number(e.claimAmount) || 0;
            t.acts += Number(e.activities) || 0;

            // Strict Requirement: All color classes stripped; uniform dark grey/black (text-gray-900)
            html += '<tr class="hover:bg-gray-50">'
                + '<td class="px-4 py-2 text-gray-900">' + (i + 1) + '</td>'
                + '<td class="px-4 py-2 font-medium text-gray-900 whitespace-nowrap">' + esc(e.name) + '</td>'
                + '<td class="px-4 py-2 text-gray-900 whitespace-nowrap">' + esc(e.department) + '</td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900 font-medium">' + Number(e.ot).toFixed(1) + '</td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900 font-medium">' + e.lates + '</td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900">' + e.daysLogged + '</td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900 font-medium">' + e.leaves + ' <span class="text-gray-600 font-normal">(' + Number(e.leaveDays).toFixed(1) + 'd)</span></td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900 font-medium">' + e.claims + '</td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900 font-medium">' + money(e.claimAmount) + '</td>'
                + '<td class="px-4 py-2 text-right tabular-nums text-gray-900 font-medium">' + e.activities + '</td>'
                + '</tr>';
        });
        body.innerHTML = html;
        foot.innerHTML = '<tr>'
            + '<td class="px-4 py-2.5 text-gray-900 font-bold" colspan="3">Selected Staff Total</td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + t.ot.toFixed(1) + '</td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + t.lates + '</td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + t.days + '</td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + t.leaves + ' <span class="text-gray-600 font-normal">(' + t.leaveDays.toFixed(1) + 'd)</span></td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + t.claims + '</td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + money(t.amt) + '</td>'
            + '<td class="px-4 py-2.5 text-right tabular-nums text-gray-900 font-bold">' + t.acts + '</td>'
            + '</tr>';
    }

    // ── Task 3: PDF Export Engine (jsPDF + AutoTable) ─────────────────────────
    function exportSummaryToPDF() {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            alert('PDF generation library is still loading. Please wait a moment.');
            return;
        }

        var jsPDF = window.jspdf.jsPDF;
        var doc = new jsPDF('p', 'mm', 'a4'); // Portrait, Millimeters, A4 (210 x 297 mm)
        var pageWidth = doc.internal.pageSize.getWidth();
        var marginX = 14;

        // 1. Header & Branding: Inject Glosev Logo & Title
        var logo = '{!! \App\Services\PdfExport::logoBase64() !!}';
        if (logo && logo.indexOf('data:image/') === 0) {
            try {
                doc.addImage(logo, 'PNG', marginX, 10, 38, 14);
            } catch (e) {
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(14);
                doc.setTextColor(0, 0, 0);
                doc.text('GLOSEV HRMS', marginX, 18);
            }
        } else {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(14);
            doc.setTextColor(0, 0, 0);
            doc.text('GLOSEV HRMS', marginX, 18);
        }

        // Formal headline
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.setTextColor(0, 0, 0);
        doc.text('Staff Performance Summary Report', pageWidth - marginX, 17, { align: 'right' });

        // Subheaders detailing active filters
        var periodLabel = lastApiResponse ? lastApiResponse.periodLabel : (dateTargetEl.options[dateTargetEl.selectedIndex] ? dateTargetEl.options[dateTargetEl.selectedIndex].text : dateTargetEl.value);
        var deptName = (departmentSelectEl && departmentSelectEl.selectedIndex >= 0) ? departmentSelectEl.options[departmentSelectEl.selectedIndex].text : 'All Departments';
        var categoryLabel = lastApiResponse ? lastApiResponse.categoryLabel : (categorySelectEl.options[categorySelectEl.selectedIndex] ? categorySelectEl.options[categorySelectEl.selectedIndex].text : categorySelectEl.value);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(70, 70, 70);
        doc.text('Period: ' + periodLabel + '  |  Department: ' + deptName + '  |  Module: ' + categoryLabel, pageWidth - marginX, 22.5, { align: 'right' });

        var dateStr = new Date().toLocaleDateString('en-MY', { day: '2-digit', month: 'short', year: 'numeric' });
        doc.text('Generated: ' + dateStr + '  |  Selected Staff: ' + selectedStaffIds.size, pageWidth - marginX, 27.5, { align: 'right' });

        // Divider Line
        doc.setDrawColor(210, 210, 210);
        doc.setLineWidth(0.3);
        doc.line(marginX, 31, pageWidth - marginX, 31);

        // 2. Summary Metrics mini-summary line
        var otText = document.getElementById('kpiOt').textContent || '0.0 h';
        var latesText = document.getElementById('kpiLates').textContent || '0';
        var leavesText = document.getElementById('kpiLeaves').textContent || '0';
        var claimsText = document.getElementById('kpiClaims').textContent || '0';
        var claimAmtText = document.getElementById('kpiClaimAmt').textContent || 'RM 0.00';
        var actsText = document.getElementById('kpiActs').textContent || '0';

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.setTextColor(0, 0, 0);
        var metricsSummary = 'Total OT: ' + otText + '   |   Lates: ' + latesText + '   |   Leaves: ' + leavesText + '   |   Claims: ' + claimsText + ' (' + claimAmtText + ')   |   Activities: ' + actsText;
        doc.text('Summary Totals: ' + metricsSummary, marginX, 36.5);

        // 3. Embed the Chart as base64 image (Critical Guardrail)
        var chart = window.myLineChart || performanceChart;
        var nextY = 41;
        if (chart && typeof chart.toBase64Image === 'function') {
            try {
                var chartBase64 = chart.toBase64Image();
                doc.addImage(chartBase64, 'PNG', marginX, nextY, 182, 78);
                nextY += 82;
            } catch (err) {
                console.warn('Could not extract chart image:', err);
                nextY += 5;
            }
        }

        // 4. Embed the Data Table using doc.autoTable
        var tableEl = document.getElementById('performanceTable');
        if (tableEl && typeof doc.autoTable === 'function') {
            doc.autoTable({
                html: '#performanceTable',
                startY: nextY,
                margin: { left: marginX, right: marginX, bottom: 15 },
                theme: 'grid',
                styles: {
                    fontSize: 8,
                    textColor: [0, 0, 0], // Strict black/dark grey text
                    lineColor: [210, 210, 210],
                    lineWidth: 0.15,
                    cellPadding: 2
                },
                headStyles: {
                    fillColor: [243, 244, 246],
                    textColor: [0, 0, 0],
                    fontStyle: 'bold',
                    lineColor: [190, 190, 190],
                    lineWidth: 0.2
                },
                footStyles: {
                    fillColor: [243, 244, 246],
                    textColor: [0, 0, 0],
                    fontStyle: 'bold',
                    lineColor: [190, 190, 190],
                    lineWidth: 0.2
                },
                columnStyles: {
                    0: { halign: 'left', cellWidth: 8 },
                    1: { halign: 'left' },
                    2: { halign: 'left' },
                    3: { halign: 'right' },
                    4: { halign: 'right' },
                    5: { halign: 'right' },
                    6: { halign: 'right' },
                    7: { halign: 'right' },
                    8: { halign: 'right' },
                    9: { halign: 'right' }
                }
            });
        }

        // 5. Footer page numbers
        var totalPages = doc.internal.getNumberOfPages();
        for (var i = 1; i <= totalPages; i++) {
            doc.setPage(i);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8);
            doc.setTextColor(120, 120, 120);
            doc.text('Page ' + i + ' of ' + totalPages, pageWidth / 2, doc.internal.pageSize.getHeight() - 7, { align: 'center' });
        }

        // Save the file dynamically
        var safeTarget = (dateTargetEl.value || '2026').replace(/[^a-zA-Z0-9_-]+/g, '_');
        doc.save('HR_Performance_Summary_' + safeTarget + '.pdf');
    }

    // Expose globally for button click
    window.exportSummaryToPDF = exportSummaryToPDF;

    // ── Event Wiring ──────────────────────────────────────────────────────────
    categorySelectEl.addEventListener('change', loadData);
    filterTypeEl.addEventListener('change', function () {
        populatePeriods(filterTypeEl.value, null);
        loadData();
    });
    dateTargetEl.addEventListener('change', loadData);
    generateBtn.addEventListener('click', loadData);

    // ── Default State Initialization (Current Quarter, Claims Approved) ──────
    categorySelectEl.value = DEFAULT_CATEGORY || 'CLAIMS';
    filterTypeEl.value = DEFAULT_FILTER || 'QUARTERLY';
    populatePeriods(filterTypeEl.value, DEFAULT_TARGET);

    // Automatically load data on page open without requiring a button click
    loadData();
})();
</script>
@endpush
