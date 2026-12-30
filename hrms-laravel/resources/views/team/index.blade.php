{{-- Replaces: hrms-java/HRMS/web/team.jsp (read-only team overview) --}}
@extends('layouts.app')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/details-modal.css') }}" />

    <!-- jsPDF & AutoTable for Branded Executive PDF Reporting -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>

    <style>
        /* ── Tab active style ── */
        .tab-btn.tab-active {
            background-color: white;
            color: var(--color-primary, #C0282D);
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
            font-weight: 600;
        }

        /* ── Sortable col header ── */
        th.sortable { cursor: pointer; user-select: none; }
        th.sortable:hover { color: var(--color-primary, #C0282D); }
    </style>
@endpush

@section('content')
@php
    $tones = [
        'teal' => ['bg-teal-500', 'bg-teal-50 text-teal-700'],
        'amber' => ['bg-amber-400', 'bg-amber-50 text-amber-700'],
        'emerald' => ['bg-emerald-500', 'bg-emerald-50 text-emerald-700'],
        'blue' => ['bg-blue-500', 'bg-blue-50 text-blue-700'],
        'purple' => ['bg-purple-500', 'bg-purple-50 text-purple-700'],
        'gray' => ['bg-gray-300', 'bg-gray-100 text-gray-500'],
    ];
    $cntWorking = $cntDone = $cntLate = $cntLeave = $cntOut = $cntNotIn = 0;
    foreach ($teamTodayStatus as $s) {
        match (true) {
            str_starts_with($s['status'], 'Completed') => $cntDone++,
            str_starts_with($s['status'], 'Late') => $cntLate++,
            str_starts_with($s['status'], 'Clocked In') => $cntWorking++,
            str_starts_with($s['status'], 'On Leave') => $cntLeave++,
            str_starts_with($s['status'], 'Outstation') => $cntOut++,
            default => $cntNotIn++,
        };
    }
    $cntTotal = count($teamTodayStatus);
    $cntPresent = $cntWorking + $cntDone + $cntLate;
    $pct = fn (int $n) => $cntTotal > 0 ? rtrim(rtrim(number_format($n * 100.0 / $cntTotal, 10, '.', ''), '0'), '.') : '0';
    $kpis = [
        ['Pending Leaves', $pendingLeaves, 'event_busy'],
        ['Pending Claims', $pendingClaims, 'payments'],
        ['Pending Activities', $pendingActivities, 'pending_actions'],
    ];
@endphp

        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-md mb-xl">
            <div>
                <h1 class="font-display-lg text-display-lg text-on-surface tracking-tight leading-tight mb-xs">Team Overview</h1>
                <p class="font-body-lg text-body-lg text-secondary">
                    Read-only view of your team's leave, claims, and activity submissions.
                    To approve or reject, visit
                    <a href="{{ route('approvals.index') }}" class="text-primary font-semibold hover:underline">Approvals</a>.
                </p>
            </div>
        </div>

        <!-- ── KPI Quick Info ── -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-md mb-lg">

            <!-- Team Members -->
            <div class="stat-card relative overflow-hidden">
                <span class="absolute inset-x-0 top-0 h-[3px] bg-primary"></span>
                <div class="flex justify-between items-start">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Team Members</p>
                        <p class="font-display-lg text-display-lg text-on-surface leading-none">{{ $memberCount }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-primary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">group</span>
                    </div>
                </div>
                <p class="font-body-md text-body-md text-secondary mt-md">Reporting to you</p>
            </div>

            @foreach ($kpis as [$label, $count, $icon])
            <div class="stat-card relative overflow-hidden">
                <span class="absolute inset-x-0 top-0 h-[3px] {{ $count > 0 ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
                <div class="flex justify-between items-start">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">{{ $label }}</p>
                        <p class="font-display-lg text-display-lg text-on-surface leading-none">{{ $count }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl {{ $count > 0 ? 'bg-amber-50' : 'bg-emerald-50' }} flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined {{ $count > 0 ? 'text-amber-600' : 'text-emerald-600' }} text-[20px]" style="font-variation-settings:'FILL' 1;">{{ $icon }}</span>
                    </div>
                </div>
                <p class="font-label-sm text-label-sm mt-md flex items-center gap-xs {{ $count > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                    <span class="material-symbols-outlined text-[14px]" style="font-variation-settings:'FILL' 1;">{{ $count > 0 ? 'schedule' : 'check_circle' }}</span>
                    {{ $count > 0 ? 'Awaiting approval' : 'All clear' }}
                </p>
            </div>
            @endforeach
        </div>

        <!-- ── Who's In Today ── -->
        <section class="widget-card mb-xl" aria-labelledby="whoInTitle">
            <div class="widget-header flex-wrap">
                <div class="flex items-center gap-sm">
                    <span class="relative flex w-2.5 h-2.5" aria-hidden="true">
                        <span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span>
                        <span class="relative inline-flex w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                    </span>
                    <h3 id="whoInTitle" class="font-headline-md text-headline-md text-on-surface">Who's In Today</h3>
                </div>
                <span class="inline-flex items-center gap-xs font-label-sm text-label-sm text-secondary">
                    <span class="material-symbols-outlined text-[16px]">calendar_today</span>
                    {{ $todayFormatted }}
                </span>
            </div>

            <div class="widget-body">
                @if ($cntTotal === 0)
                    <div class="flex flex-col items-center justify-center gap-xs py-lg text-center">
                        <div class="w-12 h-12 rounded-xl bg-surface-container flex items-center justify-center">
                            <span class="material-symbols-outlined text-secondary text-[24px]">group_off</span>
                        </div>
                        <p class="font-body-md text-body-md text-secondary">No active subordinate records available.</p>
                    </div>
                @else
                    <!-- Summary: present count + segmented bar + legend -->
                    <div class="flex flex-col lg:flex-row lg:items-center gap-md mb-lg">
                        <div class="flex items-baseline gap-xs shrink-0">
                            <span class="font-display-lg text-display-lg text-on-surface leading-none">{{ $cntPresent }}</span>
                            <span class="font-body-md text-body-md text-secondary">of {{ $cntTotal }} present</span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex w-full h-2.5 rounded-[999px] overflow-hidden bg-surface-container" role="img"
                                 aria-label="{{ $cntPresent }} of {{ $cntTotal }} team members present today">
                                <div class="bg-emerald-500 h-full transition-all duration-700" style="width:{{ $pct($cntWorking) }}%"></div>
                                <div class="bg-teal-500 h-full transition-all duration-700" style="width:{{ $pct($cntDone) }}%"></div>
                                <div class="bg-amber-400 h-full transition-all duration-700" style="width:{{ $pct($cntLate) }}%"></div>
                                <div class="bg-purple-500 h-full transition-all duration-700" style="width:{{ $pct($cntOut) }}%"></div>
                                <div class="bg-blue-500 h-full transition-all duration-700" style="width:{{ $pct($cntLeave) }}%"></div>
                            </div>
                            <div class="flex flex-wrap gap-x-md gap-y-xs mt-sm font-label-sm text-label-sm text-secondary">
                                <span class="inline-flex items-center gap-xs"><span class="w-2 h-2 rounded-sm bg-emerald-500"></span>Working {{ $cntWorking }}</span>
                                <span class="inline-flex items-center gap-xs"><span class="w-2 h-2 rounded-sm bg-teal-500"></span>Completed {{ $cntDone }}</span>
                                <span class="inline-flex items-center gap-xs"><span class="w-2 h-2 rounded-sm bg-amber-400"></span>Late {{ $cntLate }}</span>
                                <span class="inline-flex items-center gap-xs"><span class="w-2 h-2 rounded-sm bg-purple-500"></span>Outstation {{ $cntOut }}</span>
                                <span class="inline-flex items-center gap-xs"><span class="w-2 h-2 rounded-sm bg-blue-500"></span>On leave {{ $cntLeave }}</span>
                                <span class="inline-flex items-center gap-xs"><span class="w-2 h-2 rounded-sm bg-gray-300"></span>Not in {{ $cntNotIn }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Member cards -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-md">
                        @foreach ($teamTodayStatus as $s)
                        @php
                            $text = $s['status'];
                            $inner = str_contains($text, '(') ? substr($text, strpos($text, '(') + 1) : '';
                            $inner = strlen($inner) > 0 ? substr($inner, 0, -1) : '';
                            $atTime = fn () => (str_contains($text, '@ ') ? substr($text, strpos($text, '@ ') + 2) : '');
                            $beforeParen = fn () => (str_contains($atTime(), ' (') ? substr($atTime(), 0, strpos($atTime(), ' (')) : $atTime());
                            if (str_starts_with($text, 'Completed')) {
                                [$stLabel, $stDetail, $stIcon, $tone] = ['Completed', $inner, 'task_alt', 'teal'];
                            } elseif (str_starts_with($text, 'Late')) {
                                [$stLabel, $stDetail, $stIcon, $tone] = ['Late', $beforeParen().' · '.$inner, 'schedule', 'amber'];
                            } elseif (str_starts_with($text, 'Clocked In')) {
                                [$stLabel, $stDetail, $stIcon, $tone] = ['Working', $beforeParen().' · '.$inner, 'login', 'emerald'];
                            } elseif (str_starts_with($text, 'On Leave')) {
                                [$stLabel, $stDetail, $stIcon, $tone] = ['On leave', $inner, 'beach_access', 'blue'];
                            } elseif (str_starts_with($text, 'Outstation')) {
                                [$stLabel, $stDetail, $stIcon, $tone] = ['Outstation', $inner, 'directions_car', 'purple'];
                            } else {
                                [$stLabel, $stDetail, $stIcon, $tone] = ['Not in yet', 'No clock-in today', 'hourglass_empty', 'gray'];
                            }
                        @endphp
                        <div class="relative flex items-center gap-md p-md rounded-xl border border-outline-variant/60 bg-white
                                    hover:shadow-[0_4px_20px_-4px_rgba(183,19,26,0.10)] hover:-translate-y-px transition-all duration-200 overflow-hidden">
                            <span class="absolute left-0 inset-y-0 w-1 {{ $tones[$tone][0] }}"></span>
                            <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 font-bold text-sm {{ $tones[$tone][1] }}">
                                {{ $s['full_name'] !== null && $s['full_name'] !== '' ? mb_strtoupper(mb_substr($s['full_name'], 0, 1)) : '?' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="font-body-lg text-body-lg font-semibold text-on-surface truncate m-clamp-2">{{ $s['full_name'] }}</p>
                                <p class="font-label-sm text-label-sm text-secondary truncate">{{ $s['role_name'] }}</p>
                            </div>
                            <div class="text-right shrink-0 max-w-[45%]">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold {{ $tones[$tone][1] }}">
                                    <span class="material-symbols-outlined text-[13px]" style="font-variation-settings:'FILL' 1;">{{ $stIcon }}</span>{{ $stLabel }}
                                </span>
                                <p class="font-label-sm text-label-sm text-secondary mt-1 truncate" title="{{ $stDetail }}">{{ $stDetail }}</p>
                            </div>
                        </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <!-- ══════════════════════════════════════════════════════
             AI WORKFORCE & CROSS-MODULE INSIGHTS (HOD & CEO only)
             The /api/ai-analytics endpoint belongs to module 18.
        ══════════════════════════════════════════════════════ -->
        @if ($showAiPanel)
        <section id="aiInsightsPanel" class="bg-gradient-to-r from-indigo-50/60 via-white to-blue-50/60 border border-indigo-200 rounded-xl shadow-sm p-4 mb-6" aria-labelledby="aiInsightsTitle">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-violet-500 flex items-center justify-center shadow-sm shrink-0">
                        <span class="material-symbols-outlined text-white text-[22px]" style="font-variation-settings:'FILL' 1;">auto_awesome</span>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 id="aiInsightsTitle" class="text-[15px] font-bold text-indigo-950">AI Workforce &amp; Cross-Module Insights</h2>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200" title="Employee names, emails and contact details are replaced with EMP_TARGET tokens before any data leaves the server. Payroll data is never accessed.">
                                <span class="material-symbols-outlined text-[13px]" style="font-variation-settings:'FILL' 1;">verified_user</span>
                                Privacy Protected (Anonymized)
                            </span>
                            <span id="aiSourceBadge" class="hidden inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border"></span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Targeted Single-Employee Analysis &middot; Leave, Claims &amp; Activities &middot;
                            <span id="aiLastUpdated">Idle / Ready</span>
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start lg:self-center">
                    <div class="relative">
                        <select id="ai-employee-select" onchange="if (this.value) openAIModal(this.value, false); else onEmployeeSelectChange();"
                                class="text-xs border border-indigo-300 rounded-lg bg-white/95 px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-400 text-indigo-950 font-medium shadow-2xs">
                            <option value="">-- Select Team Member --</option>
                            @foreach ($teamMembers as $m)
                                <option value="{{ $m->id }}" data-id="{{ $m->id }}" id="opt-emp-{{ $m->id }}">{{ $m->full_name }} &mdash; {{ $m->department_name }} ({{ $m->role_name }})</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="button" id="aiAnalyzeBtn" onclick="triggerSingleEmployeeAnalysis(false)"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 shadow-sm transition-all disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer">
                        <span class="material-symbols-outlined text-[16px]" id="aiAnalyzeIcon">auto_awesome</span>
                        <span id="aiAnalyzeLabel">Analyze Employee</span>
                    </button>

                    <button type="button" id="aiRefreshBtn" onclick="triggerSingleEmployeeAnalysis(true)"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-indigo-700 bg-white border border-indigo-200 hover:bg-indigo-50 shadow-2xs transition-all disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            title="Force refresh analysis for selected employee">
                        <span class="material-symbols-outlined text-[16px]" id="aiRefreshIcon">refresh</span>
                        <span id="aiRefreshLabel">Refresh</span>
                    </button>

                    <button type="button" id="aiToggleBtn" onclick="toggleAiPanel()"
                            class="w-8 h-8 rounded-lg border border-indigo-200 bg-white/80 hover:bg-indigo-50 text-indigo-700 flex items-center justify-center transition-colors"
                            title="Collapse / expand">
                        <span class="material-symbols-outlined text-[18px]" id="aiToggleIcon">expand_less</span>
                    </button>
                </div>
            </div>

            <p id="aiStatusMsg" class="hidden mt-3 text-xs px-3 py-2 rounded-lg border"></p>

            <div id="aiLoadingState" class="hidden mt-4 p-6 bg-indigo-50/70 border border-indigo-100 rounded-xl flex flex-col items-center justify-center gap-2 text-center">
                <div class="inline-flex items-center gap-2 text-indigo-700 font-semibold text-sm">
                    <span class="material-symbols-outlined animate-spin text-[22px]">progress_activity</span>
                    <span>Analyzing employee records with Gemini AI...</span>
                </div>
                <p class="text-xs text-indigo-900/60 max-w-md">Anonymizing employee identity to EMP_TARGET, querying cross-module leave, claims, and attendance timestamps, and computing Administrative Compliance &amp; Availability metrics.</p>
            </div>

            <div id="aiIdleState" class="mt-4 p-5 bg-white/80 border border-dashed border-indigo-200 rounded-xl flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-[20px]">person_search</span>
                </div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Select a team member from the dropdown above and click <strong class="text-indigo-900">'Analyze Employee'</strong> to generate objective AI insights on their <strong class="text-indigo-900">Administrative Compliance Score</strong> and <strong class="text-indigo-900">Availability &amp; Engagement Index</strong>.
                </p>
            </div>

            <div id="aiInsightsBody" class="hidden flex flex-col gap-4 mt-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-gray-500 flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[16px] text-emerald-600">fact_check</span>
                                    Administrative Compliance
                                </span>
                                <p id="compliance-detail" class="text-[11px] text-gray-500 mt-0.5">Receipts, MC verification &amp; punch-in adherence</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span id="compliance-score" class="text-lg font-extrabold text-gray-900">100/100</span>
                                <span id="compliance-grade-badge" class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-700">Grade A</span>
                            </div>
                        </div>
                        <div class="w-full bg-gray-200 h-2 rounded">
                            <div id="compliance-bar" class="bg-emerald-600 h-2 rounded transition-all duration-500" style="width: 100%;"></div>
                        </div>
                    </div>

                    <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-gray-500 flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[16px] text-blue-600">event_available</span>
                                    Availability &amp; Engagement
                                </span>
                                <p id="availability-detail" class="text-[11px] text-gray-500 mt-0.5">OT commitment, attendance &amp; unplanned leave ratio</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span id="availability-score" class="text-sm font-extrabold text-gray-900">0%</span>
                                <span id="engagement-level-badge" class="px-3 py-1 rounded-full text-xs font-bold uppercase bg-blue-100 text-blue-700">Consistent Availability</span>
                            </div>
                        </div>
                        <div class="w-full bg-gray-200 h-2 rounded">
                            <div id="availability-bar" class="bg-blue-600 h-2 rounded transition-all duration-500" style="width: 0%;"></div>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                    <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-indigo-700 mb-2">
                        <span class="material-symbols-outlined text-[16px]">summarize</span>
                        Executive Summary
                    </div>
                    <p id="executive-digest" class="text-gray-800 text-lg leading-relaxed"></p>
                    <div class="flex flex-wrap items-center gap-2 mt-3">
                        <span id="teamTrendBadge" class="hidden"></span>
                        <span id="teamConfidenceBadge" class="hidden"></span>
                    </div>
                    <p id="teamTrendText" class="hidden text-xs text-gray-500 mt-1.5"></p>
                    <p id="teamConfidenceText" class="hidden text-xs text-gray-500 mt-0.5"></p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                        <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-gray-600 mb-2">
                            <span class="material-symbols-outlined text-[16px] text-emerald-600">thumb_up</span>
                            <span id="teamStrengthsTitle">Strengths</span>
                        </div>
                        <ul id="teamStrengths" class="list-disc pl-5 space-y-2 text-sm text-gray-800"></ul>
                    </div>
                    <div id="teamAreasCard" class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                        <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-gray-600 mb-2">
                            <span class="material-symbols-outlined text-[16px] text-amber-600">visibility</span>
                            Areas to watch
                        </div>
                        <ul id="teamAreas" class="list-disc pl-5 space-y-2 text-sm text-gray-800"></ul>
                    </div>
                </div>

                <div id="teamReviewsCard" class="hidden bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                    <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-gray-600 mb-1">
                        <span class="material-symbols-outlined text-[16px] text-slate-600">fact_check</span>
                        Points to verify
                    </div>
                    <p class="text-[11px] text-gray-500 mb-2">Flagged by automatic record checks. Most have an ordinary explanation.</p>
                    <ul id="teamReviews" class="list-disc pl-5 space-y-2 text-sm text-gray-800"></ul>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                    <div class="bg-blue-50 border-l-4 border-blue-500 p-3 rounded-r-lg">
                        <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-blue-800 mb-1.5">
                            <span class="material-symbols-outlined text-[16px] text-blue-600">checklist</span>
                            <span id="teamActionsTitle">Actions</span>
                        </div>
                        <ul id="teamActions" class="list-disc pl-5 space-y-1.5 text-sm text-gray-800"></ul>
                    </div>
                </div>
            </div>
        </section>
        @endif

        @include('team._ranking')

        <!-- Category navigation bar & report controls toolbar -->
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-4 mb-md flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-3.5">
                <div class="flex flex-wrap items-center bg-surface-container-highest p-[4px] rounded-xl border border-outline-variant shadow-soft self-start">
                    <button type="button" id="tab-btn-members" onclick="showTab('members')"
                            class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px] align-text-bottom mr-1">group</span>Members
                    </button>
                    <button type="button" id="tab-btn-leaves" onclick="showTab('leaves')"
                            class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px] align-text-bottom mr-1">event_available</span>Leaves
                    </button>
                    <button type="button" id="tab-btn-claims" onclick="showTab('claims')"
                            class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px] align-text-bottom mr-1">receipt_long</span>Claims
                    </button>
                    <button type="button" id="tab-btn-activities" onclick="showTab('activities')"
                            class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px] align-text-bottom mr-1">assignment</span>Activities
                    </button>
                    <button type="button" id="tab-btn-attendance" onclick="showTab('attendance')"
                            class="tab-btn font-label-sm px-md py-[6px] rounded-lg transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px] align-text-bottom mr-1">schedule</span>Attendance
                        @if ($pendingAttendanceCorrections > 0)
                            <span class="ml-1 px-1.5 py-0.2 rounded-full bg-red-500 text-white text-[10px] font-bold">
                                {{ $pendingAttendanceCorrections }}
                            </span>
                        @endif
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <button id="exportPdfBtn" type="button" onclick="exportCurrentTabToPdf()"
                            class="bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded inline-flex items-center gap-2 text-xs shadow-sm transition-colors cursor-pointer shrink-0">
                        <span class="material-symbols-outlined text-[18px]">picture_as_pdf</span>
                        <span>Export PDF Report</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-4 w-full">
                <div class="flex-1 min-w-[200px] max-w-sm">
                    <label for="searchInput" class="block text-xs font-semibold text-gray-700 mb-1">Search</label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-secondary text-[18px]">search</span>
                        <input type="text" id="searchInput" placeholder="Search by name, department, type…"
                               oninput="filterTable()"
                               class="w-full pl-9 pr-3 py-2 text-sm border border-gray-200 rounded-lg bg-white text-gray-700 focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors" />
                    </div>
                </div>

                <div class="min-w-[160px] max-w-[220px]">
                    <label for="staffFilter" class="block text-xs font-semibold text-gray-700 mb-1">Staff</label>
                    <select id="staffFilter" onchange="filterTable()"
                            class="w-full text-sm border border-gray-200 rounded-lg bg-white text-gray-700 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                        <option value="">All Staff</option>
                        @foreach ($teamMembers as $m)
                            <option value="{{ $m->full_name }}">{{ $m->full_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-[150px] max-w-[190px]">
                    <label for="dateRangeFilter" class="block text-xs font-semibold text-gray-700 mb-1">Date Range</label>
                    <select id="dateRangeFilter" onchange="onDateRangeFilterChange()"
                            class="w-full text-sm border border-gray-200 rounded-lg bg-white text-gray-700 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                        <option value="ALL">All Dates</option>
                        <option value="THIS_WEEK">This Week</option>
                        <option value="THIS_MONTH">This Month</option>
                        <option value="CUSTOM">Custom Range</option>
                    </select>
                </div>

                <div id="customDateRangeWrapper" class="hidden flex items-center gap-2 transition-all duration-300 max-w-sm">
                    <div class="max-w-[150px]">
                        <label for="customStartDate" class="block text-xs font-semibold text-gray-700 mb-1">Start Date</label>
                        <input type="date" id="customStartDate" onchange="filterTable()"
                               class="w-full max-w-[150px] text-xs border border-gray-200 rounded-lg bg-white text-gray-700 px-2.5 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary"
                               title="Start Date" />
                    </div>
                    <span class="text-xs text-gray-400 font-medium pt-5">to</span>
                    <div class="max-w-[150px]">
                        <label for="customEndDate" class="block text-xs font-semibold text-gray-700 mb-1">End Date</label>
                        <input type="date" id="customEndDate" onchange="filterTable()"
                               class="w-full max-w-[150px] text-xs border border-gray-200 rounded-lg bg-white text-gray-700 px-2.5 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary"
                               title="End Date" />
                    </div>
                </div>

                <div class="min-w-[140px] max-w-[180px]">
                    <label for="statusFilter" class="block text-xs font-semibold text-gray-700 mb-1">Status</label>
                    <select id="statusFilter" onchange="filterTable()"
                            class="w-full text-sm border border-gray-200 rounded-lg bg-white text-gray-700 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-colors">
                        <option value="">All</option>
                        <option value="PENDING">Pending</option>
                        <option value="APPROVED">Approved</option>
                        <option value="REJECTED">Rejected</option>
                        <option value="COMPLETED">Completed</option>
                        <option value="BLOCKED">Payment Blocked</option>
                        <option value="INCOMPLETE">Incomplete</option>
                        <option value="EXPIRED">Expired</option>
                        <option value="CANCELLED">Cancelled</option>
                        <option value="PRESENT">Present</option>
                        <option value="LATE">Late</option>
                        <option value="MISSED_PUNCH">Missed Punch</option>
                    </select>
                </div>

                <div>
                    <button type="button" onclick="resetReportFilters()"
                            class="text-xs font-semibold text-gray-700 hover:text-gray-900 px-3 py-2 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors cursor-pointer"
                            title="Reset all filters">
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- TAB: MEMBERS -->
        <section id="section-members" class="widget-card mb-xl">
            <div class="widget-header flex justify-between items-center">
                <div>
                    <h2 class="font-headline-md text-headline-md text-on-surface">Team Members</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">All active staff in your reporting scope.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse m-cards" id="tbl-members">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Name</th>
                            <th class="py-[14px] px-lg">Department</th>
                            <th class="py-[14px] px-lg">Role</th>
                            <th class="py-[14px] px-lg">Employment Type</th>
                            <th class="py-[14px] px-lg">Email</th>
                            <th class="py-[14px] px-lg">Hire Date</th>
                            @if ($showAiPanel)
                                <th class="py-[14px] px-lg text-right" data-m="actions">AI Analytics</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($teamMembers as $m)
                            <tr class="hover:bg-surface-container-lowest transition-colors filterable-row"
                                id="member-row-{{ $m->id }}"
                                data-id="{{ $m->id }}"
                                data-user-id="{{ $m->id }}"
                                data-staff="{{ $m->full_name }}"
                                data-date="{{ $m->hire_date }}"
                                data-search="{{ $m->full_name }} {{ $m->department_name }} {{ $m->role_name }} {{ $m->employment_type }} {{ $m->email }}"
                                data-status="">
                                <td class="py-md px-lg align-middle">
                                    <div class="flex items-center gap-sm">
                                        <div class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center shrink-0">
                                            <span class="text-primary font-bold text-[13px]">
                                                {{ mb_strtoupper(mb_substr((string) $m->full_name, 0, 1)) }}
                                            </span>
                                        </div>
                                        <span class="font-semibold text-on-surface">{{ $m->full_name }}</span>
                                    </div>
                                </td>
                                <td class="py-md px-lg align-middle text-secondary">{{ $m->department_name }}</td>
                                <td class="py-md px-lg align-middle">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-surface-container border border-outline-variant text-secondary">
                                        {{ $m->role_name }}
                                    </span>
                                </td>
                                <td class="py-md px-lg align-middle text-secondary">{{ ($m->employment_type ?? '') === '' ? '—' : $m->employment_type }}</td>
                                <td class="py-md px-lg align-middle text-secondary">{{ $m->email }}</td>
                                <td class="py-md px-lg align-middle text-secondary">{{ ($m->hire_date ?? '') === '' ? '—' : $m->hire_date }}</td>
                                @if ($showAiPanel)
                                    <td class="py-md px-lg align-middle text-right">
                                        <input type="hidden" id="aiUserId-{{ $m->id }}" value="{{ $m->id }}" />
                                        <div id="aiModal-{{ $m->id }}" class="hidden" data-user-id="{{ $m->id }}"></div>
                                        <button type="button"
                                                id="btn-analyze-{{ $m->id }}"
                                                data-id="{{ $m->id }}"
                                                data-user-id="{{ $m->id }}"
                                                onclick="openAIModal('{{ $m->id }}')"
                                                class="inline-flex items-center gap-1 px-3 py-1 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 rounded-md font-semibold text-xs transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined text-[14px]">auto_awesome</span>
                                            Analyze
                                        </button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $showAiPanel ? 7 : 6 }}" class="py-xl text-center text-secondary">No team members found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB: LEAVES -->
        <section id="section-leaves" class="widget-card mb-xl hidden">
            <div class="widget-header flex justify-between items-center">
                <div>
                    <h2 class="font-headline-md text-headline-md text-on-surface">Leave Requests</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">All leave submissions across your team (read-only).</p>
                </div>
                <a href="{{ route('approvals.index', ['tab' => 'leaves']) }}"
                   class="btn-secondary appearance-none text-sm !px-3 !py-1.5">
                    <span class="material-symbols-outlined text-[16px]">open_in_new</span> Approve
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse m-cards" id="tbl-leaves">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Employee</th>
                            <th class="py-[14px] px-lg">Leave Type</th>
                            <th class="py-[14px] px-lg">Date Range</th>
                            <th class="py-[14px] px-lg text-center">Days</th>
                            <th class="py-[14px] px-lg text-center">Status</th>
                            <th class="py-[14px] px-lg text-right" data-m="actions">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($teamLeaves as $lr)
                            @php
                                $start = $lr->start_date?->format('Y-m-d');
                                $end = $lr->end_date?->format('Y-m-d');
                                $leaveLabel = match ($lr->leave_type) {
                                    'AL' => 'Annual Leave', 'MC' => 'Medical Leave', 'EL' => 'Emergency Leave',
                                    'UL' => 'Unpaid Leave', 'HL' => 'Hajj Leave', default => $lr->leave_type,
                                };
                                [$statusCss, $dotCss] = match ($lr->status) {
                                    'APPROVED' => ['bg-green-50 text-green-700 border border-green-200', 'bg-green-500'],
                                    'REJECTED' => ['bg-red-50 text-red-700 border border-red-200', 'bg-red-500'],
                                    'EXPIRED', 'CANCELLED' => ['bg-slate-100 text-slate-500 border border-slate-200', 'bg-slate-400'],
                                    default => ['bg-amber-50 text-amber-700 border border-amber-200', 'bg-amber-500'],
                                };
                                $modalArgs = [$lr->employee_name, $lr->leave_type, $start, $end, (string) $lr->days(), $lr->remarks, $lr->status, $lr->mc_slip_url];
                            @endphp
                            <tr class="hover:bg-surface-container-lowest transition-colors filterable-row"
                                data-staff="{{ $lr->employee_name }}"
                                data-date="{{ $start }}"
                                data-end-date="{{ $end }}"
                                data-search="{{ $lr->employee_name }} {{ $lr->leave_type }} {{ $lr->remarks }}"
                                data-status="{{ $lr->status }}">
                                <td class="py-md px-lg align-middle font-semibold">{{ $lr->employee_name }}</td>
                                <td class="py-md px-lg align-middle">
                                    <div class="flex items-center gap-[8px]">
                                        <span class="w-2 h-2 rounded-full {{ $lr->leave_type == 'MC' ? 'bg-tertiary' : ($lr->leave_type == 'EL' ? 'bg-secondary' : 'bg-primary') }}"></span>
                                        {{ $leaveLabel }}
                                    </div>
                                </td>
                                <td class="py-md px-lg align-middle text-secondary whitespace-nowrap">{{ $start }} &ndash; {{ $end }}</td>
                                <td class="py-md px-lg align-middle text-center font-semibold">{{ $lr->days() }}</td>
                                <td class="py-md px-lg align-middle text-center">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusCss }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $dotCss }}"></span>
                                        {{ $lr->status }}
                                    </span>
                                </td>
                                <td class="py-md px-lg align-middle text-right">
                                    <button type="button"
                                            class="px-3 py-1 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-md font-medium text-sm transition-colors"
                                            onclick="openLeaveModal.apply(null, {{ \Illuminate\Support\Js::from(array_map(fn ($v) => $v ?? '', $modalArgs)) }})">
                                        View Details
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-xl text-center text-secondary">No leave requests found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB: CLAIMS -->
        <section id="section-claims" class="widget-card mb-xl hidden">
            <div class="widget-header flex justify-between items-center">
                <div>
                    <h2 class="font-headline-md text-headline-md text-on-surface">Claims</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">All claim submissions across your team (read-only).</p>
                </div>
                <a href="{{ route('approvals.index', ['tab' => 'claims']) }}"
                   class="btn-secondary appearance-none text-sm !px-3 !py-1.5">
                    <span class="material-symbols-outlined text-[16px]">open_in_new</span> Approve
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse m-cards" id="tbl-claims">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Employee</th>
                            <th class="py-[14px] px-lg">Department</th>
                            <th class="py-[14px] px-lg">Type</th>
                            <th class="py-[14px] px-lg text-right">Amount (MYR)</th>
                            <th class="py-[14px] px-lg text-center">Status</th>
                            <th class="py-[14px] px-lg text-right" data-m="actions">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($teamClaims as $cl)
                            @php
                                $purchase = $cl->purchase_date?->format('Y-m-d');
                                $itemsJson = json_encode($cl->relationLoaded('items') ? $cl->items->map(fn ($i) => [
                                    'category' => $i->item_category, 'description' => $i->item_description,
                                    'amount' => round((float) $i->item_amount, 2),
                                ])->values()->all() : [], JSON_UNESCAPED_UNICODE);
                                $statusCss = match ($cl->status) {
                                    'COMPLETED' => 'bg-green-50 text-green-700 border border-green-200',
                                    'REJECTED', 'BLOCKED' => 'bg-red-50 text-red-700 border border-red-200',
                                    'INCOMPLETE' => 'bg-orange-50 text-orange-700 border border-orange-200',
                                    'EXPIRED' => 'bg-slate-100 text-slate-500 border border-slate-200',
                                    default => 'bg-amber-50 text-amber-700 border border-amber-200',
                                };
                            @endphp
                            <tr class="hover:bg-surface-container-lowest transition-colors filterable-row"
                                data-staff="{{ $cl->employee_name }}"
                                data-date="{{ $purchase }}"
                                data-search="{{ $cl->employee_name }} {{ $cl->department_name }} {{ $cl->claim_type }} {{ $cl->typeLabel() }} {{ $cl->remarks }}"
                                data-status="{{ $cl->status }}">
                                <td class="py-md px-lg align-middle font-semibold">{{ $cl->employee_name }}</td>
                                <td class="py-md px-lg align-middle text-secondary">{{ $cl->department_name }}</td>
                                <td class="py-md px-lg align-middle">{{ $cl->typeLabel() }}</td>
                                <td class="py-md px-lg align-middle text-right font-semibold tabular-nums">
                                    {{ number_format((float) $cl->amount, 2) }}
                                </td>
                                <td class="py-md px-lg align-middle text-center">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusCss }}">
                                        {{ $cl->status }}
                                    </span>
                                </td>
                                <td class="py-md px-lg align-middle text-right">
                                    <button type="button"
                                            class="px-3 py-1 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-md font-medium text-sm transition-colors"
                                            data-emp="{{ $cl->employee_name }}"
                                            data-type="{{ $cl->claim_type }}"
                                            data-type-label="{{ $cl->typeLabel() }}"
                                            data-amount="{{ $cl->amount }}"
                                            data-remarks="{{ $cl->remarks }}"
                                            data-status="{{ $cl->status }}"
                                            data-date="{{ $purchase }}"
                                            data-receipt="{{ $cl->receipt_url }}"
                                            data-blocked-at="{{ $cl->blocked_at?->format('Y-m-d H:i') }}"
                                            data-blocked-reason="{{ $cl->block_reason }}"
                                            data-items="{{ $itemsJson }}"
                                            onclick="openClaimModal(this)">
                                        View Details
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-xl text-center text-secondary">No claim submissions found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB: ACTIVITIES -->
        <section id="section-activities" class="widget-card mb-xl hidden">
            <div class="widget-header flex justify-between items-center">
                <div>
                    <h2 class="font-headline-md text-headline-md text-on-surface">Activity Reports</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">All activity submissions across your team (read-only).</p>
                </div>
                <a href="{{ route('approvals.index', ['tab' => 'activities']) }}"
                   class="btn-secondary appearance-none text-sm !px-3 !py-1.5">
                    <span class="material-symbols-outlined text-[16px]">open_in_new</span> Approve
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse m-cards" id="tbl-activities">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Employee</th>
                            <th class="py-[14px] px-lg">Category</th>
                            <th class="py-[14px] px-lg">Activity</th>
                            <th class="py-[14px] px-lg">Date</th>
                            <th class="py-[14px] px-lg">Time</th>
                            <th class="py-[14px] px-lg text-center">Status</th>
                            <th class="py-[14px] px-lg text-right" data-m="actions">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($teamActivities as $ar)
                            @php
                                $adate = $ar->activity_date?->format('Y-m-d') ?? 'N/A';
                                $atime = $ar->formattedTime();
                                $catCss = match ($ar->category) {
                                    'MEETING' => 'bg-blue-50 text-blue-700 border-blue-200',
                                    'TRAINING' => 'bg-violet-50 text-violet-700 border-violet-200',
                                    'OUTSTATION' => 'bg-orange-50 text-orange-700 border-orange-200',
                                    default => 'bg-teal-50 text-teal-700 border-teal-200',
                                };
                                $statusCss = match ($ar->status) {
                                    'APPROVED' => 'bg-green-50 text-green-700 border border-green-200',
                                    'REJECTED' => 'bg-red-50 text-red-700 border border-red-200',
                                    'EXPIRED' => 'bg-slate-100 text-slate-500 border border-slate-200',
                                    default => 'bg-amber-50 text-amber-700 border border-amber-200',
                                };
                                $modalArgs = [$ar->employee_name, $ar->categoryLabel(), $ar->activity_name, $adate, $atime,
                                    $ar->location, $ar->client_name, $ar->activity_details, $ar->status, $ar->document_url];
                            @endphp
                            <tr class="hover:bg-surface-container-lowest transition-colors filterable-row"
                                data-staff="{{ $ar->employee_name }}"
                                data-date="{{ $ar->activity_date?->format('Y-m-d') }}"
                                data-search="{{ $ar->employee_name }} {{ $ar->category }} {{ $ar->categoryLabel() }} {{ $ar->activity_name }} {{ $ar->location }} {{ $ar->client_name }}"
                                data-status="{{ $ar->status }}">
                                <td class="py-md px-lg align-middle font-semibold">{{ $ar->employee_name }}</td>
                                <td class="py-md px-lg align-middle">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold border {{ $catCss }}">
                                        {{ $ar->categoryLabel() }}
                                    </span>
                                </td>
                                <td class="py-md px-lg align-middle max-w-[200px] truncate" title="{{ $ar->activity_name }}">{{ $ar->activity_name }}</td>
                                <td class="py-md px-lg align-middle text-secondary whitespace-nowrap">{{ $adate }}</td>
                                <td class="py-md px-lg align-middle text-secondary whitespace-nowrap">{{ $atime }}</td>
                                <td class="py-md px-lg align-middle text-center">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusCss }}">
                                        {{ $ar->status }}
                                    </span>
                                </td>
                                <td class="py-md px-lg align-middle text-right">
                                    <button type="button"
                                            class="px-3 py-1 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-md font-medium text-sm transition-colors"
                                            onclick="openActivityModal.apply(null, {{ \Illuminate\Support\Js::from(array_map(fn ($v) => $v ?? '', $modalArgs)) }})">
                                        View Details
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-xl text-center text-secondary">No activity reports found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB: ATTENDANCE -->
        <section id="section-attendance" class="widget-card mb-xl hidden">
            <div class="widget-header flex justify-between items-center">
                <div>
                    <h2 class="font-headline-md text-headline-md text-on-surface">Subordinate Attendance Logs</h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">Inspect attendance history and review pending regularization requests.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse m-cards" id="tbl-attendance">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Employee</th>
                            <th class="py-[14px] px-lg">Date</th>
                            <th class="py-[14px] px-lg">Work Mode</th>
                            <th class="py-[14px] px-lg">Clock In</th>
                            <th class="py-[14px] px-lg">Clock Out</th>
                            <th class="py-[14px] px-lg text-center">Hours</th>
                            <th class="py-[14px] px-lg text-center">Total Overtime</th>
                            <th class="py-[14px] px-lg text-center">Status</th>
                            <th class="py-[14px] px-lg">Remarks / Correction</th>
                            <th class="py-[14px] px-lg text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($teamAttendance as $att)
                            @php
                                $modeCss = match ($att->work_mode) {
                                    'WFH' => 'bg-blue-50 text-blue-700 border border-blue-200',
                                    'OUTSTATION' => 'bg-purple-50 text-purple-700 border border-purple-200',
                                    default => 'bg-gray-100 text-gray-700 border border-gray-200',
                                };
                                $statusCss = match ($att->status) {
                                    'PRESENT' => 'bg-green-50 text-green-700 border border-green-200',
                                    'LATE' => 'bg-amber-50 text-amber-700 border border-amber-200',
                                    'MISSED_PUNCH' => 'bg-red-50 text-red-700 border border-red-200',
                                    default => 'bg-gray-100 text-gray-700 border border-gray-200',
                                };
                                $isoIn = $att->clock_in_time ? $att->clock_in_time->format('Y-m-d\TH:i:s') : '';
                                $isoOut = $att->clock_out_time ? $att->clock_out_time->format('Y-m-d\TH:i:s') : '';
                                $amendArgs = [(string) $att->id, $att->employee_name, $att->isoDate(), $isoIn, $isoOut, $att->status, $att->work_mode];
                            @endphp
                            <tr class="hover:bg-surface-container-lowest transition-colors filterable-row"
                                data-staff="{{ $att->employee_name }}"
                                data-date="{{ $att->isoDate() }}"
                                data-search="{{ $att->employee_name }} {{ $att->work_mode }} {{ $att->shiftLabel() }} {{ $att->status }} {{ $att->remarks }}"
                                data-status="{{ $att->status }}"
                                data-ot="{{ $att->overtimeText() }}">
                                <td class="py-md px-lg align-middle font-semibold">{{ $att->employee_name }}</td>
                                <td class="py-md px-lg align-middle whitespace-nowrap">{{ $att->isoDate() }}</td>
                                <td class="py-md px-lg align-middle whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $modeCss }}">
                                        {{ $att->work_mode }}
                                    </span>
                                    @if ($att->shiftLabel())<div class="text-[11px] font-semibold text-secondary mt-0.5">{{ $att->shiftLabel() }}</div>@endif
                                </td>
                                <td class="py-md px-lg align-middle text-secondary whitespace-nowrap">{{ $att->clockInText() }}</td>
                                <td class="py-md px-lg align-middle text-secondary whitespace-nowrap">{{ $att->clockOutText() }}</td>
                                <td class="py-md px-lg align-middle text-center font-semibold">{{ $att->hours() }}</td>
                                <td class="py-md px-lg align-middle text-center whitespace-nowrap {{ $att->overtimeMinutes() > 0 ? 'text-green-600 font-bold' : 'text-secondary' }}">
                                    {{ $att->overtimeText() }}
                                </td>
                                <td class="py-md px-lg align-middle text-center">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusCss }}">
                                        {{ $att->status }}
                                    </span>
                                </td>
                                <td class="py-md px-lg align-middle text-xs text-secondary max-w-xs">
                                    <div>{{ $att->remarks ?? '—' }}</div>
                                    @if ($att->correction_requested)
                                        <div class="mt-1 p-2 rounded bg-amber-50 border border-amber-200 text-amber-900 text-[11px]">
                                            <span class="font-bold">Proposed Out:</span> {{ $att->proposed_clock_out ? $att->proposed_clock_out->format('h:i A') : '—' }}<br/>
                                            <span class="font-bold">Reason:</span> {{ $att->correction_reason }}
                                        </div>
                                    @endif
                                    @if ($att->isAmended())
                                        <div class="mt-1">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800 border border-amber-300"
                                                  title="Amended by {{ $att->amended_by_name ?? ($att->amendment_reason !== null ? 'Superadmin' : '') }}: {{ $att->amendment_reason }}">
                                                Amended
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td class="py-md px-lg align-middle text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if ($att->correction_requested && ! $isSuperAdmin)
                                            <span class="text-xs text-gray-400 font-medium">Awaiting Superadmin</span>
                                        @endif
                                        @if ($att->correction_requested && $isSuperAdmin)
                                            <form method="POST" action="{{ route('attendance.approveCorrection') }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="logId" value="{{ $att->id }}" />
                                                <input type="hidden" name="redirectUrl" value="{{ route('team.index', ['tab' => 'attendance']) }}" />
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-colors cursor-pointer">
                                                    Approve
                                                </button>
                                            </form>
                                        @endif
                                        @if ($isSuperAdmin)
                                            <button type="button"
                                                    onclick="openAmendAttendanceModal.apply(null, {{ \Illuminate\Support\Js::from(array_map(fn ($v) => $v ?? '', $amendArgs)) }})"
                                                    class="px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-semibold transition-colors flex items-center gap-1 cursor-pointer"
                                                    title="Superadmin Historical Amendment">
                                                <span class="material-symbols-outlined text-xs">edit_note</span> Amend
                                            </button>
                                        @endif
                                        @if (! $att->correction_requested && ! $isSuperAdmin)
                                            <span class="text-gray-300">&mdash;</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-xl text-center text-secondary">No attendance records found for your team.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/ai-review.js') }}"></script>
    <script src="{{ asset('assets/js/details-modal.js') }}"></script>
    <script src="{{ asset('assets/js/team-ranking.js') }}"></script>

<script>
    // ── Tab switching & Multi-Criteria Filtering ───────────────────────────────
    const TAB_IDS = ['members', 'leaves', 'claims', 'activities', 'attendance'];
    const TAB_LABELS = {
        members:    'Members',
        leaves:     'Leaves',
        claims:     'Claims',
        activities: 'Activities',
        attendance: 'Attendance'
    };
    let currentActiveTab = 'members';

    function showTab(name) {
        currentActiveTab = TAB_IDS.includes(name) ? name : 'members';
        TAB_IDS.forEach(id => {
            const sec = document.getElementById('section-' + id);
            const btn = document.getElementById('tab-btn-' + id);
            if (sec) sec.classList.toggle('hidden', id !== currentActiveTab);
            if (btn) btn.classList.toggle('tab-active', id === currentActiveTab);
        });
        filterTable();
    }

    function onDateRangeFilterChange() {
        const rangeVal = document.getElementById('dateRangeFilter').value;
        const customWrapper = document.getElementById('customDateRangeWrapper');
        if (customWrapper) {
            if (rangeVal === 'CUSTOM') {
                customWrapper.classList.remove('hidden');
                customWrapper.classList.add('flex');
            } else {
                customWrapper.classList.add('hidden');
                customWrapper.classList.remove('flex');
            }
        }
        filterTable();
    }

    function resetReportFilters() {
        const searchEl = document.getElementById('searchInput');
        const staffEl  = document.getElementById('staffFilter');
        const dateEl   = document.getElementById('dateRangeFilter');
        const startEl  = document.getElementById('customStartDate');
        const endEl    = document.getElementById('customEndDate');
        const statusEl = document.getElementById('statusFilter');
        const customWrapper = document.getElementById('customDateRangeWrapper');

        if (searchEl) searchEl.value = '';
        if (staffEl)  staffEl.value  = '';
        if (dateEl)   dateEl.value   = 'ALL';
        if (startEl)  startEl.value  = '';
        if (endEl)    endEl.value    = '';
        if (statusEl) statusEl.value = '';
        if (customWrapper) {
            customWrapper.classList.add('hidden');
            customWrapper.classList.remove('flex');
        }
        filterTable();
    }

    function parseIsoDateLocal(isoStr) {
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

    function getActiveDateBounds() {
        const rangeEl = document.getElementById('dateRangeFilter');
        const mode = rangeEl ? rangeEl.value : 'ALL';
        if (!mode || mode === 'ALL') return null;

        const now = new Date();
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 0, 0, 0, 0);

        if (mode === 'THIS_WEEK') {
            // Monday-to-Sunday of current week
            const dayOfWeek = today.getDay(); // 0=Sun, 1=Mon, ...
            const diffToMonday = (dayOfWeek === 0 ? -6 : 1 - dayOfWeek);
            const start = new Date(today);
            start.setDate(today.getDate() + diffToMonday);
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

        if (mode === 'CUSTOM') {
            const startStr = document.getElementById('customStartDate') ? document.getElementById('customStartDate').value : '';
            const endStr   = document.getElementById('customEndDate')   ? document.getElementById('customEndDate').value   : '';
            const start = parseIsoDateLocal(startStr);
            const end   = parseIsoDateLocal(endStr);
            if (end) end.setHours(23, 59, 59, 999);
            if (!start && !end) return null;
            return { start: start, end: end };
        }

        return null;
    }

    function filterTable() {
        const searchEl = document.getElementById('searchInput');
        const staffEl  = document.getElementById('staffFilter');
        const statusEl = document.getElementById('statusFilter');

        const query  = searchEl ? searchEl.value.trim().toLowerCase() : '';
        const staff  = staffEl  ? staffEl.value.trim().toLowerCase()  : '';
        const status = statusEl ? statusEl.value.trim().toUpperCase() : '';
        const bounds = getActiveDateBounds();

        document.querySelectorAll('.filterable-row').forEach(row => {
            const searchText = (row.dataset.search || '').toLowerCase();
            const rowStaff   = (row.dataset.staff  || '').toLowerCase();
            const rowStatus  = (row.dataset.status || '').toUpperCase();
            const rowDateStr = row.dataset.date || '';
            const rowEndStr  = row.dataset.endDate || rowDateStr;

            const matchSearch = !query || searchText.includes(query) || rowStaff.includes(query);
            const matchStaff  = !staff || rowStaff === staff;
            const matchStatus = !status || (status === 'PENDING' ? rowStatus.includes('PENDING') : rowStatus === status);

            let matchDate = true;
            if (bounds) {
                const dStart = parseIsoDateLocal(rowDateStr);
                const dEnd   = parseIsoDateLocal(rowEndStr) || dStart;
                if (!dStart) {
                    matchDate = false;
                } else {
                    const afterStart = !bounds.start || (dEnd >= bounds.start);
                    const beforeEnd  = !bounds.end   || (dStart <= bounds.end);
                    matchDate = afterStart && beforeEnd;
                }
            }

            row.style.display = (matchSearch && matchStaff && matchStatus && matchDate) ? '' : 'none';
        });
    }

    // ── Formal Executive PDF Export Engine (jsPDF + AutoTable) ─────────────────
    const logoBase64 = @json($logo);

    function formatReportTimestamp(dateObj) {
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const dd = String(dateObj.getDate()).padStart(2, '0');
        const mmm = months[dateObj.getMonth()];
        const yyyy = dateObj.getFullYear();
        return dd + '-' + mmm + '-' + yyyy;
    }

    function exportCurrentTabToPdf() {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            alert('PDF export library is still loading. Please try again in a moment.');
            return;
        }

        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });

        const activeSection = document.getElementById('section-' + currentActiveTab);
        const activeTable   = document.getElementById('tbl-' + currentActiveTab);
        if (!activeTable) {
            alert('No active data table found to export.');
            return;
        }

        // Determine non-action column indices from <thead>
        const thElements = Array.from(activeTable.querySelectorAll('thead tr th'));
        const excludedHeaders = ['DETAILS', 'AI ANALYTICS', 'ACTION'];
        const includedIndices = [];
        const tableHeaders = [];

        thElements.forEach((th, idx) => {
            const label = (th.textContent || '').replace(/\s+/g, ' ').trim();
            if (!excludedHeaders.includes(label.toUpperCase())) {
                includedIndices.push(idx);
                tableHeaders.push(label);
            }
        });

        // Collect visible filtered rows from <tbody>
        const visibleRows = [];
        const rowElements = Array.from(activeTable.querySelectorAll('tbody tr.filterable-row'));
        rowElements.forEach(tr => {
            if (tr.style.display === 'none') return;
            const tds = Array.from(tr.querySelectorAll('td'));
            const rowData = includedIndices.map(colIdx => {
                const cell = tds[colIdx];
                if (!cell) return '';
                const clone = cell.cloneNode(true);
                clone.querySelectorAll('.material-symbols-outlined').forEach(ic => ic.remove());
                let txt = (clone.innerText || clone.textContent || '').replace(/\s+/g, ' ').trim();
                txt = txt.replace(/apartment/gi, 'Office').replace(/\bOffice\s+Office\b/gi, 'Office');
                return txt;
            });
            visibleRows.push(rowData);
        });

        // Build Metadata strings
        const now = new Date();
        const generatedDateStr = formatReportTimestamp(now);
        const categoryLabel = TAB_LABELS[currentActiveTab] || currentActiveTab.toUpperCase();

        const staffEl  = document.getElementById('staffFilter');
        const staffVal = (staffEl && staffEl.value) ? staffEl.value : 'All';

        const statusEl  = document.getElementById('statusFilter');
        const statusVal = (statusEl && statusEl.value) ? statusEl.options[statusEl.selectedIndex].text : 'All';

        const dateEl  = document.getElementById('dateRangeFilter');
        let dateLabel = (dateEl && dateEl.value !== 'ALL') ? dateEl.options[dateEl.selectedIndex].text : 'All Dates';
        if (dateEl && dateEl.value === 'CUSTOM') {
            const s = document.getElementById('customStartDate') ? document.getElementById('customStartDate').value : '';
            const e = document.getElementById('customEndDate')   ? document.getElementById('customEndDate').value   : '';
            dateLabel = (s || 'Start') + ' to ' + (e || 'End');
        }

        const pageWidth  = doc.internal.pageSize.getWidth();
        const pageHeight = doc.internal.pageSize.getHeight();
        const marginX    = 14;

        // 1. Header: Embed Glosev Logo on the left (14, 10, 40, 15) and right-aligned document title
        if (logoBase64 && logoBase64.startsWith('data:image/')) {
            try {
                doc.addImage(logoBase64, 'PNG', 14, 10, 40, 15);
            } catch (imgErr) {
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

        const docTitle = 'TEAM ACTIVITY & LEAVE REPORT';
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.setTextColor(31, 41, 55);
        doc.text(docTitle, pageWidth - marginX, 18, { align: 'right' });

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(107, 114, 128);
        doc.text('GLOSEV HRMS — Executive Reporting (' + categoryLabel + ')', pageWidth - marginX, 23.5, { align: 'right' });

        // Divider line under header
        doc.setDrawColor(209, 213, 219);
        doc.setLineWidth(0.3);
        doc.line(marginX, 27.5, pageWidth - marginX, 27.5);

        // 2. Metadata Section below header
        const metadataLine = 'Generated: ' + generatedDateStr +
                             ' | Staff: ' + staffVal +
                             ' | Category: ' + categoryLabel +
                             ' | Date Range: ' + dateLabel +
                             ' | Status: ' + statusVal +
                             ' | Records: ' + visibleRows.length;

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(75, 85, 99);
        doc.text(metadataLine, marginX, 33);

        // 3. Formal Data Table via AutoTable with conditional "Late" highlighting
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
                // Check if the cell contains the word "Late" (case-insensitive)
                if (data.cell.raw && data.cell.raw.toString().toLowerCase().includes('late')) {
                    // Highlight the box with a soft red background and bold dark red text
                    data.cell.styles.fillColor = [254, 226, 226]; // Tailwind red-100
                    data.cell.styles.textColor = [185, 28, 28];   // Tailwind red-700
                    data.cell.styles.fontStyle = 'bold';
                }
            }
        });

        // 4. Footer: Centered page numbers ("Page 1 of X") on every page
        const totalPages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= totalPages; i++) {
            doc.setPage(i);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(107, 114, 128);
            const footerText = 'Page ' + i + ' of ' + totalPages;
            doc.text(footerText, pageWidth / 2, pageHeight - 8, { align: 'center' });
        }

        const safeCategory = categoryLabel.toLowerCase().replace(/[^a-z0-9]+/g, '_');
        doc.save('Glosev_HRMS_Team_' + safeCategory + '_' + generatedDateStr + '.pdf');
    }

    // Activate the initial tab passed from controller (or default to 'members')
    showTab(@json($activeTab));

    // ── Read-only View Details (shared GlosevModal, same look as the Approval page) ──
    const TEAM_UPLOADS = @json(url('/uploads').'/');
    const TEAM_READONLY_NOTE =
        '<div class="flex items-center gap-sm pt-sm border-t border-outline-variant">' +
        '<span class="material-symbols-outlined text-secondary text-[16px]">info</span>' +
        '<p class="text-xs text-secondary">This is a read-only view. To take action, go to ' +
        '<a href="' + @json(route('approvals.index')) + '" class="text-primary font-semibold hover:underline">Approvals</a>.</p></div>';

    function openLeaveModal(emp, type, startDate, endDate, days, remarks, status, slipUrl) {
        const leaveLabels = {AL:'Annual Leave',MC:'Medical Leave',EL:'Emergency Leave',UL:'Unpaid Leave',HL:'Hajj Leave'};
        GlosevModal.open({
            title: 'Leave Request Details',
            badge: GlosevModal.leaveStatus(status),
            body: GlosevModal.leaveBody({
                employee: emp, typeLabel: leaveLabels[type] || type,
                start: startDate, end: endDate, days: days, remarks: remarks,
                slipUrl: slipUrl, uploadsBase: TEAM_UPLOADS
            }) + TEAM_READONLY_NOTE
        });
    }

    function openClaimModal(btn) {
        let items = [];
        try { items = JSON.parse(btn.getAttribute('data-items') || '[]'); } catch (e) { items = []; }
        const typeLabel = btn.getAttribute('data-type-label') || 'Claim';
        const status = btn.getAttribute('data-status');
        GlosevModal.open({
            title: typeLabel + ' Details',
            badge: GlosevModal.claimStatus(status),
            body: GlosevModal.claimBody({
                employee: btn.getAttribute('data-emp'), type: btn.getAttribute('data-type'), typeLabel: typeLabel,
                amount: btn.getAttribute('data-amount'), date: btn.getAttribute('data-date'), status: status,
                remarks: btn.getAttribute('data-remarks'), receipt: btn.getAttribute('data-receipt'),
                blockedAt: btn.getAttribute('data-blocked-at'), blockedReason: btn.getAttribute('data-blocked-reason'),
                items: items, mileage: false, uploadsBase: TEAM_UPLOADS
            }) + TEAM_READONLY_NOTE
        });
    }

    function openActivityModal(emp, category, actName, date, time, location, client, details, status, docUrl) {
        GlosevModal.open({
            title: 'Activity Report Details',
            badge: GlosevModal.activityStatus(status),
            body: GlosevModal.activityBody({
                employee: emp, category: category, activityName: actName, date: date, time: time,
                location: location, client: client, details: details, docUrl: docUrl, uploadsBase: TEAM_UPLOADS
            }) + TEAM_READONLY_NOTE
        });
    }

    // ── AI Workforce & Cross-Module Insights ──────────────────────────────────
    const contextPath = @json(rtrim(url('/'), '/'));

    function toggleAiPanel() {
        var body = document.getElementById('aiInsightsBody');
        var icon = document.getElementById('aiToggleIcon');
        if (!body || !icon) return;
        var isHidden = body.classList.toggle('hidden');
        icon.textContent = isHidden ? 'expand_more' : 'expand_less';
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function onEmployeeSelectChange() {
        var statusMsg = document.getElementById('aiStatusMsg');
        if (statusMsg) {
            statusMsg.classList.add('hidden');
            statusMsg.textContent = '';
        }
    }

    function triggerSingleEmployeeAnalysis(forceRefresh) {
        var select = document.getElementById('ai-employee-select');
        if (!select) return;
        var userId = select.value;
        if (!userId || userId.trim() === '') {
            var statusMsg = document.getElementById('aiStatusMsg');
            if (statusMsg) {
                statusMsg.className = 'mt-3 text-xs px-3 py-2 rounded-lg border bg-amber-50 border-amber-200 text-amber-900 block';
                statusMsg.textContent = 'Please select a team member from the dropdown first.';
            }
            select.focus();
            return;
        }
        openAIModal(userId, forceRefresh);
    }

    function openAIModal(userIdOrEl, forceRefresh) {
        var userId = userIdOrEl;
        if (userIdOrEl && typeof userIdOrEl === 'object' && userIdOrEl.getAttribute) {
            userId = userIdOrEl.getAttribute('data-id');
        }
        if (!userId || String(userId).trim() === '') return;
        userId = String(userId).trim();

        var select = document.getElementById('ai-employee-select');
        if (select && select.value !== userId) {
            select.value = userId;
        }

        var panel = document.getElementById('aiInsightsPanel');
        if (!panel) return;
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        // Task 1: Immediately clear previous data from the DOM before making the API call
        var complianceScoreValue = document.getElementById('compliance-score');
        var complianceGradeBadge = document.getElementById('compliance-grade-badge');
        var complianceBar = document.getElementById('compliance-bar');
        var complianceDetail = document.getElementById('compliance-detail');
        var availabilityScoreValue = document.getElementById('availability-score');
        var availabilityBar = document.getElementById('availability-bar');
        var engagementLevelBadge = document.getElementById('engagement-level-badge');
        var availabilityDetail = document.getElementById('availability-detail');

        if (complianceScoreValue) complianceScoreValue.innerText = 'Loading...';
        if (complianceBar) complianceBar.style.width = '0%';
        if (complianceGradeBadge) {
            complianceGradeBadge.textContent = '...';
            complianceGradeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-gray-100 text-gray-600';
        }
        if (availabilityScoreValue) availabilityScoreValue.innerText = '...';
        if (availabilityBar) availabilityBar.style.width = '0%';
        if (engagementLevelBadge) {
            engagementLevelBadge.textContent = '...';
            engagementLevelBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-gray-100 text-gray-600';
        }
        document.getElementById('executive-digest').innerText = 'Analyzing...';
        clearAiReview('team');

        var analyzeBtn = document.getElementById('aiAnalyzeBtn');
        var analyzeIcon = document.getElementById('aiAnalyzeIcon');
        var analyzeLabel = document.getElementById('aiAnalyzeLabel');
        var refreshBtn = document.getElementById('aiRefreshBtn');
        var refreshIcon = document.getElementById('aiRefreshIcon');
        var lastUpdated = document.getElementById('aiLastUpdated');
        var statusMsg = document.getElementById('aiStatusMsg');
        var sourceBadge = document.getElementById('aiSourceBadge');

        var idleState = document.getElementById('aiIdleState');
        var loadingState = document.getElementById('aiLoadingState');
        var insightsBody = document.getElementById('aiInsightsBody');

        var execSummary = document.getElementById('executive-digest');

        // Loading visual state
        if (analyzeBtn) analyzeBtn.disabled = true;
        if (refreshBtn) refreshBtn.disabled = true;
        if (analyzeIcon) analyzeIcon.classList.add('animate-spin');
        if (analyzeLabel) analyzeLabel.textContent = 'Analyzing...';
        if (refreshIcon) refreshIcon.classList.add('animate-spin');

        if (statusMsg) {
            statusMsg.classList.add('hidden');
            statusMsg.textContent = '';
        }

        if (idleState) idleState.classList.add('hidden');
        if (insightsBody) insightsBody.classList.remove('hidden');
        if (loadingState) loadingState.classList.remove('hidden');

        // Task 2: Prepend contextPath to /api/ai-analytics?target_user_id=
        var url = contextPath + '/api/ai-analytics?target_user_id=' + encodeURIComponent(userId)
            + '&targetUserId=' + encodeURIComponent(userId)
            + '&userId=' + encodeURIComponent(userId)
            + (forceRefresh ? '&refresh=true' : '') + '&_t=' + Date.now();
        var method = forceRefresh ? 'POST' : 'GET';

        fetch(url, { method: method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, cache: 'no-store' })
            .then(function(res) {
                return res.json().then(function(data) {
                    return { ok: res.ok, status: res.status, data: data };
                });
            })
            .then(function(result) {
                if (!result.ok || result.data.error) {
                    throw new Error(result.data.error || ('Request failed (HTTP ' + result.status + ')'));
                }
                var d = result.data;

                if (loadingState) loadingState.classList.add('hidden');
                if (insightsBody) insightsBody.classList.remove('hidden');

                // Last updated timestamp & target employee
                if (lastUpdated) {
                    var empName = d.targetEmployeeName || 'Selected Employee';
                    var updatedText = empName + ' \u00B7 ' + (d.fromCache ? ('Cached (' + d.generatedAt + ')') : 'Updated just now');
                    lastUpdated.textContent = updatedText;
                }

                // AI source badge (Gemini vs fallback)
                if (sourceBadge) {
                    sourceBadge.classList.remove('hidden');
                    if (d.source === 'GEMINI') {
                        sourceBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border bg-indigo-50 text-indigo-700 border-indigo-200';
                        sourceBadge.textContent = 'Gemini AI';
                    } else {
                        sourceBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border bg-slate-50 text-slate-700 border-slate-200';
                        sourceBadge.textContent = 'Rule-Based Engine';
                    }
                }

                // Status message (e.g. throttling or info)
                if (statusMsg && d.statusMessage) {
                    statusMsg.className = 'mt-3 text-xs px-3 py-2 rounded-lg border bg-blue-50/70 border-blue-200 text-blue-900 block';
                    statusMsg.textContent = d.statusMessage;
                }

                // Top Row Col 1: Administrative Compliance Score & Grade
                var compScore = (typeof d.compliance_score === 'number') ? d.compliance_score : 100;
                compScore = Math.max(0, Math.min(100, compScore));
                var compGrade = d.compliance_grade || (compScore >= 90 ? 'A' : (compScore >= 80 ? 'B' : (compScore >= 70 ? 'C' : (compScore >= 60 ? 'D' : 'F'))));
                if (complianceScoreValue) complianceScoreValue.innerText = compScore + '/100';
                if (complianceBar) {
                    complianceBar.style.width = compScore + '%';
                    complianceBar.className = (compScore >= 90 ? 'bg-emerald-600' : (compScore >= 75 ? 'bg-amber-500' : 'bg-rose-600')) + ' h-2 rounded transition-all duration-500';
                }
                if (complianceGradeBadge) {
                    complianceGradeBadge.textContent = 'Grade ' + compGrade;
                    if (compScore >= 90) {
                        complianceGradeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-700';
                    } else if (compScore >= 75) {
                        complianceGradeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-amber-100 text-amber-700';
                    } else {
                        complianceGradeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-rose-100 text-rose-700';
                    }
                }
                if (complianceDetail) {
                    var incAdv = d.incomplete_cash_advances || 0;
                    var autoMc = d.auto_converted_mc_count || 0;
                    var attInf = d.attendance_infractions_count || 0;
                    if (incAdv === 0 && autoMc === 0 && attInf === 0) {
                        complianceDetail.textContent = '0 protocol infractions \u00B7 All receipts & punch-ins verified';
                    } else {
                        complianceDetail.textContent = 'Deductions: ' + incAdv + ' Incomplete Cash Adv, ' + autoMc + ' Auto-MC, ' + attInf + ' Late/Missed Punch';
                    }
                }

                // Top Row Col 2: Availability & Engagement Index
                var availScore = (typeof d.availability_score === 'number') ? d.availability_score : ((typeof d.workload_score === 'number') ? d.workload_score : 75);
                availScore = Math.max(0, Math.min(100, availScore));
                var engLevel = d.engagement_level || 'Consistent Availability';
                if (availabilityScoreValue) availabilityScoreValue.innerText = availScore + '%';
                if (availabilityBar) availabilityBar.style.width = availScore + '%';
                if (engagementLevelBadge) {
                    engagementLevelBadge.textContent = engLevel;
                    if (engLevel.toUpperCase().indexOf('HIGHLY ENGAGED') !== -1 || engLevel.toUpperCase().indexOf('HIGH AVAILABILITY') !== -1) {
                        engagementLevelBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-700';
                    } else if (engLevel.toUpperCase().indexOf('LOW AVAILABILITY') !== -1 || engLevel.toUpperCase().indexOf('DISRUPTION') !== -1) {
                        engagementLevelBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-amber-100 text-amber-700';
                    } else {
                        engagementLevelBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-blue-100 text-blue-700';
                    }
                }
                if (availabilityDetail) {
                    var otHrs = (typeof d.total_ot_hours === 'number') ? d.total_ot_hours.toFixed(1) : '0.0';
                    var perfDays = d.perfect_attendance_days || 0;
                    var unpRatio = (typeof d.unplanned_leave_ratio === 'number') ? d.unplanned_leave_ratio.toFixed(1) : '0.0';
                    availabilityDetail.textContent = 'Net OT: ' + otHrs + 'h \u00B7 Perfect Attendance: ' + perfDays + 'd \u00B7 Unplanned Leave: ' + unpRatio + '%';
                }

                // Middle Row: Summary
                if (execSummary) {
                    execSummary.innerText = d.summary || d.executiveSummary || 'No summary available for this employee.';
                }

                // Strengths, areas to watch, trend, confidence, points to verify and actions
                renderAiReview(d, 'team');
            })
            .catch(function(err) {
                console.error('Failed to load AI insights:', err);
                if (loadingState) loadingState.classList.add('hidden');
                if (idleState) idleState.classList.remove('hidden');
                if (statusMsg) {
                    statusMsg.className = 'mt-3 text-xs px-3 py-2 rounded-lg border bg-rose-50 border-rose-200 text-rose-800 block';
                    statusMsg.textContent = 'Could not load AI Insights: ' + (err.message || 'Network error');
                }
                if (lastUpdated) lastUpdated.textContent = 'Failed';
            })
            .finally(function() {
                if (analyzeBtn) analyzeBtn.disabled = false;
                if (refreshBtn) refreshBtn.disabled = false;
                if (analyzeIcon) analyzeIcon.classList.remove('animate-spin');
                if (analyzeLabel) analyzeLabel.textContent = 'Analyze Employee';
                if (refreshIcon) refreshIcon.classList.remove('animate-spin');
            });
    }

    function loadAiInsightsForUser(targetUserId, forceRefresh) {
        openAIModal(targetUserId, forceRefresh);
    }

    // ── Superadmin Historical Attendance Amendment Modal ──
    function openAmendAttendanceModal(id, empName, date, clockIn, clockOut, status, workMode) {
        document.getElementById('amendLogId').value = id;
        document.getElementById('amendEmpName').textContent = empName;
        document.getElementById('amendDate').textContent = date;
        document.getElementById('amendClockIn').value = (clockIn && clockIn !== 'null') ? clockIn.replace(' ', 'T').substring(0, 19) : '';
        document.getElementById('amendClockOut').value = (clockOut && clockOut !== 'null') ? clockOut.replace(' ', 'T').substring(0, 19) : '';
        document.getElementById('amendStatus').value = status || 'PRESENT';
        document.getElementById('amendWorkMode').value = workMode || 'OFFICE';
        document.getElementById('amendReason').value = '';

        const modal = document.getElementById('amendAttendanceModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeAmendAttendanceModal() {
        const modal = document.getElementById('amendAttendanceModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>

<!-- ══════════════════════════════════════════════════════
     SUPERADMIN HISTORICAL AMENDMENT MODAL (ATTENDANCE)
══════════════════════════════════════════════════════ -->
<div id="amendAttendanceModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl border border-gray-200 shadow-xl max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-amber-600 text-xl">edit_note</span>
                <h3 class="text-base font-bold text-gray-900">Amend Attendance Record</h3>
            </div>
            <button type="button" onclick="closeAmendAttendanceModal()" class="text-gray-400 hover:text-gray-600">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <form action="{{ route('attendance.amend') }}" method="POST" class="space-y-3.5">
            @csrf
            <input type="hidden" name="action" value="amendAttendance" />
            <input type="hidden" name="logId" id="amendLogId" value="" />
            <input type="hidden" name="redirectUrl" value="{{ route('team.index', ['tab' => 'attendance']) }}" />

            <div class="grid grid-cols-2 gap-3 bg-amber-50/50 p-3 rounded-xl border border-amber-100 text-xs">
                <div>
                    <span class="text-gray-500">Employee:</span>
                    <p class="font-bold text-gray-900 truncate" id="amendEmpName">—</p>
                </div>
                <div>
                    <span class="text-gray-500">Attendance Date:</span>
                    <p class="font-bold text-gray-900" id="amendDate">—</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Clock In Time</label>
                    <input type="datetime-local" step="1" name="clockInTime" id="amendClockIn"
                           class="w-full text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Clock Out Time</label>
                    <input type="datetime-local" step="1" name="clockOutTime" id="amendClockOut"
                           class="w-full text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2" />
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Status</label>
                    <select name="status" id="amendStatus" class="w-full text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2">
                        <option value="PRESENT">PRESENT</option>
                        <option value="LATE">LATE</option>
                        <option value="HALF_DAY">HALF_DAY</option>
                        <option value="ON_LEAVE">ON_LEAVE</option>
                        <option value="ACTIVITY">ACTIVITY</option>
                        <option value="ABSENT">ABSENT</option>
                        <option value="MISSED_PUNCH">MISSED_PUNCH</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Work Mode</label>
                    <select name="workMode" id="amendWorkMode" class="w-full text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2">
                        <option value="OFFICE">OFFICE</option>
                        <option value="WFH">WFH</option>
                        <option value="OUTSTATION">OUTSTATION</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Amendment Reason (Audit Trail) <span class="text-red-500">*</span>
                </label>
                <textarea name="amendmentReason" id="amendReason" rows="2" required placeholder="Mandatory explanation for Superadmin historical correction"
                          class="w-full text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeAmendAttendanceModal()" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold text-gray-600 hover:bg-gray-100">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-sm">
                    Save Amendment
                </button>
            </div>
        </form>
    </div>
</div>

@endpush
