{{-- Replaces: hrms-java/HRMS/web/dashboard.jsp --}}
@extends('layouts.app')

@section('mainId', 'dashMain')

@push('head')
    <meta name="notification-ack-url" content="{{ route('notifications.acknowledge') }}" />
@endpush

@section('content')
    @if ($toast !== null)
    <div id="dashToast" role="alert" aria-live="assertive"
         class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm rounded-lg shadow-lg border text-body-md font-semibold max-w-sm w-[calc(100%-2rem)] {{ $toastIsError ? 'bg-error-container border-outline-variant text-on-error-container' : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed' }}">
        <span class="material-symbols-outlined text-[20px] shrink-0" style="font-variation-settings:'FILL' 1;">
            {{ $toastIsError ? 'error' : 'check_circle' }}
        </span>
        <span class="flex-1">
            {{ $toast }}
        </span>
        <button onclick="document.getElementById('dashToast').classList.add('toast-hidden')"
                aria-label="Dismiss notification"
                class="ml-auto hover:opacity-60 transition-opacity focus:outline-none">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
    </div>
    @endif

    <!-- Welcome Header -->
    <div class="mb-xl">
        <h1 class="font-display-lg text-display-lg text-on-surface tracking-tight leading-tight mb-xs">
            Good {{ $greeting }}, {{ $firstName }}!
        </h1>
        <p class="font-body-lg text-body-lg text-secondary flex items-center gap-sm flex-wrap">
            {{ $todayStr }}
            <span class="mx-xs">&middot;</span>
            {{ $userDept }} Department
            <span class="inline-flex items-center gap-xs bg-primary-fixed border border-outline-variant rounded-lg px-sm py-[2px] text-body-sm font-semibold text-primary ml-xs">
                <span class="material-symbols-outlined text-[14px]">badge</span>
                Staff ID: {{ $user->id }}
            </span>
        </p>
    </div>

    @if ($unreadNotifs->isNotEmpty())
    <div class="mb-lg space-y-2">
        @foreach ($unreadNotifs as $n)
        <div id="notif-{{ $n->id }}" data-id="{{ $n->id }}" class="relative flex items-center justify-between p-4 bg-amber-50 border border-amber-200 rounded-xl shadow-xs transition-opacity duration-300">
            <div class="flex items-center gap-3 pr-8">
                <span class="material-symbols-outlined text-amber-600">warning</span>
                <div>
                    <p class="text-xs font-bold text-amber-900">{{ $n->title }}</p>
                    <p class="text-xs text-amber-700 mt-0.5">{{ $n->message }}</p>
                </div>
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ url('/profile') }}" class="text-xs font-bold text-amber-800 underline hover:text-amber-900 shrink-0">
                    Update Profile &rarr;
                </a>
                <button type="button" onclick="dismissNotification({{ $n->id }})" class="text-gray-400 hover:text-gray-600 transition-colors p-1" title="Dismiss notification">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        </div>
        @endforeach
    </div>
    @endif

    <!-- Leave Balances -->
    @php
        $al = $balances['AL']; $mc = $balances['MC']; $el = $balances['EL'];
    @endphp
    <section aria-labelledby="leaveHeading" class="mb-xl">
        <h2 id="leaveHeading" class="font-headline-md text-headline-md text-on-surface mb-md flex items-center gap-xs">
            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">event_available</span>
            Leave Balances &mdash; {{ $currentYear }}
        </h2>

        {{-- Five boxes since the late attendance box: one row on wide screens, below that the last box fills its row --}}
        <div class="grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-md">

            <!-- Annual Leave -->
            <div class="stat-card" role="region" aria-label="Annual Leave balance">
                <div class="flex justify-between items-start mb-md">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Annual Leave</p>
                        <p class="font-display-lg text-display-lg text-on-surface">{{ $al['left'] }}</p>
                        <p class="font-body-md text-body-md text-secondary">of {{ $al['total'] }} remaining</p>
                        <p class="font-label-sm text-label-sm text-secondary">{{ $al['breakdown'] }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-primary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-primary text-[18px]" style="font-variation-settings:'FILL' 1;">beach_access</span>
                    </div>
                </div>
                <div class="leave-bar-track" role="progressbar" aria-valuenow="{{ $al['used'] }}" aria-valuemax="{{ $al['total'] }}" aria-label="{{ $al['used'] }} of {{ $al['total'] }} annual leave days used">
                    <div class="leave-bar-fill" style="width:{{ $al['pct'] }}%;"></div>
                </div>
                <p class="font-label-sm text-label-sm text-secondary mt-xs">
                    {{ $al['used'] }} day{{ $al['plural'] ? 's' : '' }} used
                </p>
            </div>

            <!-- Medical Leave -->
            <div class="stat-card" role="region" aria-label="Medical Leave balance">
                <div class="flex justify-between items-start mb-md">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Medical Leave</p>
                        <p class="font-display-lg text-display-lg text-on-surface">{{ $mc['left'] }}</p>
                        <p class="font-body-md text-body-md text-secondary">of {{ $mc['total'] }} remaining</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-tertiary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-tertiary text-[18px]" style="font-variation-settings:'FILL' 1;">medical_services</span>
                    </div>
                </div>
                <div class="leave-bar-track">
                    <div class="leave-bar-fill" style="width:{{ $mc['pct'] }}%; background:#006578;"></div>
                </div>
                <p class="font-label-sm text-label-sm text-secondary mt-xs">
                    {{ $mc['used'] }} day{{ $mc['plural'] ? 's' : '' }} used
                </p>
            </div>

            <!-- Emergency Leave -->
            <div class="stat-card" role="region" aria-label="Emergency Leave balance">
                <div class="flex justify-between items-start mb-md">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Emergency Leave</p>
                        <p class="font-display-lg text-display-lg text-on-surface">{{ $el['left'] }}</p>
                        <p class="font-body-md text-body-md text-secondary">of {{ $el['total'] }} remaining</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-secondary-container flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-secondary text-[18px]" style="font-variation-settings:'FILL' 1;">emergency</span>
                    </div>
                </div>
                <div class="leave-bar-track">
                    <div class="leave-bar-fill" style="width:{{ $el['pct'] }}%; background:#5f5e5e;"></div>
                </div>
                <p class="font-label-sm text-label-sm text-secondary mt-xs">
                    {{ $el['used'] }} day{{ $el['plural'] ? 's' : '' }} used
                </p>
            </div>

            <!-- Today's Status -->
            <div class="stat-card" role="region" aria-label="Today's attendance status">
                <div class="flex justify-between items-start mb-md">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Today&apos;s Status</p>
                        <p class="font-headline-lg text-headline-lg text-on-surface">Active</p>
                        <p class="font-body-md text-body-md text-secondary">{{ $userDept }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-primary flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-on-primary text-[18px]" style="font-variation-settings:'FILL' 1;">person_check</span>
                    </div>
                </div>
                <div class="flex items-center gap-xs">
                    <span class="w-2 h-2 rounded-full bg-tertiary animate-pulse" aria-hidden="true"></span>
                    <p class="font-label-sm text-label-sm text-tertiary">On duty &mdash; {{ $currentMonth }}</p>
                </div>
            </div>

            <!-- Late Attendance (new on request, 26 December 2026; not in Java) -->
            <div class="stat-card col-span-2 2xl:col-span-1" role="region" aria-label="Late attendance this year">
                <div class="flex justify-between items-start mb-md">
                    <div>
                        <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Late Attendance</p>
                        <p class="font-headline-lg text-headline-lg text-on-surface">{{ $lateTime }}</p>
                        <p class="font-body-md text-body-md text-secondary">total in {{ $currentYear }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-amber-600 text-[18px]" style="font-variation-settings:'FILL' 1;">schedule</span>
                    </div>
                </div>
                <p class="font-label-sm text-label-sm text-secondary">
                    @if ($lateDays === 0)
                    No late days
                    @else
                    {{ $lateDays }} late day{{ $lateDays === 1 ? '' : 's' }}, counted from 9:00&nbsp;AM
                    @endif
                </p>
            </div>

        </div>
    </section>

    <!-- AI Personal Performance Review (the /api/ai-analytics endpoint belongs to module 18) -->
    <section id="selfAiAnalyticsSection" aria-labelledby="selfAiHeading" class="mb-xl bg-gradient-to-r from-blue-50/60 via-white to-indigo-50/60 border border-blue-200 rounded-xl shadow-sm p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 flex items-center justify-center shadow-sm shrink-0">
                    <span class="material-symbols-outlined text-white text-[22px]" style="font-variation-settings:'FILL' 1;">auto_awesome</span>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="selfAiHeading" class="font-headline-md text-headline-md text-gray-900">AI Personal Performance Review</h2>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="material-symbols-outlined text-[13px]" style="font-variation-settings:'FILL' 1;">verified_user</span>
                            EMP_TARGET Tokenized
                        </span>
                        <span id="selfAiSourceBadge" class="hidden inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border"></span>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Objective self-analysis of your Administrative Compliance &amp; Availability Index &middot;
                        <span id="selfAiStatusLabel">Ready</span>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 self-start sm:self-center">
                <button type="button" id="btnGenerateSelfReview" onclick="generateSelfPerformanceReview(false)"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 shadow-sm transition-all disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer">
                    <span class="material-symbols-outlined text-[16px]" id="selfReviewIcon">auto_awesome</span>
                    <span id="selfReviewBtnText">Generate My Performance Review</span>
                </button>
                <button type="button" id="btnRefreshSelfReview" onclick="generateSelfPerformanceReview(true)"
                        class="hidden inline-flex items-center gap-1 px-2.5 py-2 rounded-lg text-xs font-semibold text-blue-700 bg-white border border-blue-200 hover:bg-blue-50 transition-all cursor-pointer"
                        title="Refresh My Review">
                    <span class="material-symbols-outlined text-[16px]" id="selfRefreshIcon">refresh</span>
                </button>
            </div>
        </div>

        <!-- Error / Status Notice -->
        <p id="selfAiErrorMsg" class="hidden mt-3 text-xs px-3 py-2 rounded-lg border"></p>

        <!-- Loading Spinner -->
        <div id="selfAiLoading" class="hidden mt-4 p-6 bg-blue-50/70 border border-blue-100 rounded-xl flex flex-col items-center justify-center gap-2 text-center">
            <div class="inline-flex items-center gap-2 text-blue-700 font-semibold text-sm">
                <span class="material-symbols-outlined animate-spin text-[22px]">progress_activity</span>
                <span>Generating your personalized performance review...</span>
            </div>
            <p class="text-xs text-blue-900/60 max-w-md">Tokenizing your profile as EMP_TARGET and evaluating your Administrative Compliance Score and Availability &amp; Engagement Index.</p>
        </div>

        <div id="selfAiResultsContainer" class="hidden flex flex-col gap-4 mt-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold uppercase tracking-wider text-gray-500 flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[16px] text-emerald-600">fact_check</span>
                                Administrative Compliance
                            </span>
                            <p id="selfComplianceDetail" class="text-[11px] text-gray-500 mt-0.5">Receipts, MC verification &amp; punch-in adherence</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span id="selfComplianceScoreValue" class="text-lg font-extrabold text-gray-900">100/100</span>
                            <span id="selfComplianceGradeBadge" class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-700">Grade A</span>
                        </div>
                    </div>
                    <div class="w-full bg-gray-200 h-2 rounded">
                        <div id="selfComplianceBar" class="bg-emerald-600 h-2 rounded transition-all duration-500" style="width: 100%;"></div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs flex flex-col justify-between gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="text-xs font-bold uppercase tracking-wider text-gray-500 flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[16px] text-blue-600">event_available</span>
                                Availability &amp; Engagement
                            </span>
                            <p id="selfAvailabilityDetail" class="text-[11px] text-gray-500 mt-0.5">OT commitment, attendance &amp; unplanned leave ratio</p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span id="selfAvailabilityScoreValue" class="text-sm font-extrabold text-gray-900">0%</span>
                            <span id="selfEngagementBadge" class="px-3 py-1 rounded-full text-xs font-bold uppercase bg-blue-100 text-blue-700">Consistent Availability</span>
                        </div>
                    </div>
                    <div class="w-full bg-gray-200 h-2 rounded">
                        <div id="selfAvailabilityBar" class="bg-blue-600 h-2 rounded transition-all duration-500" style="width: 0%;"></div>
                    </div>
                </div>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-blue-700 mb-2">
                    <span class="material-symbols-outlined text-[16px]">summarize</span>
                    Performance Summary
                </div>
                <p id="selfSummaryText" class="text-gray-800 text-lg leading-relaxed"></p>
                <div class="flex flex-wrap items-center gap-2 mt-3">
                    <span id="selfTrendBadge" class="hidden"></span>
                    <span id="selfConfidenceBadge" class="hidden"></span>
                </div>
                <p id="selfTrendText" class="hidden text-xs text-gray-500 mt-1.5"></p>
                <p id="selfConfidenceText" class="hidden text-xs text-gray-500 mt-0.5"></p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                    <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-gray-600 mb-2">
                        <span class="material-symbols-outlined text-[16px] text-emerald-600">thumb_up</span>
                        <span id="selfStrengthsTitle">Strengths</span>
                    </div>
                    <ul id="selfStrengths" class="list-disc pl-5 space-y-2 text-sm text-gray-800"></ul>
                </div>
                <div id="selfAreasCard" class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                    <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-gray-600 mb-2">
                        <span class="material-symbols-outlined text-[16px] text-amber-600">visibility</span>
                        Areas to watch
                    </div>
                    <ul id="selfAreas" class="list-disc pl-5 space-y-2 text-sm text-gray-800"></ul>
                </div>
            </div>

            <div id="selfReviewsCard" class="hidden bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-gray-600 mb-1">
                    <span class="material-symbols-outlined text-[16px] text-slate-600">fact_check</span>
                    Points to verify
                </div>
                <p class="text-[11px] text-gray-500 mb-2">Flagged by automatic record checks. Most have an ordinary explanation.</p>
                <ul id="selfReviews" class="list-disc pl-5 space-y-2 text-sm text-gray-800"></ul>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-2xs">
                <div class="bg-blue-50 border-l-4 border-blue-500 p-3 rounded-r-lg">
                    <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-blue-800 mb-1.5">
                        <span class="material-symbols-outlined text-[16px] text-blue-600">checklist</span>
                        <span id="selfActionsTitle">Actions</span>
                    </div>
                    <ul id="selfActions" class="list-disc pl-5 space-y-1.5 text-sm text-gray-800"></ul>
                </div>
            </div>
        </div>
    </section>

    <!-- Supervisor Widgets -->
    @if ($isSupervisor)
    @php
        $rows = [
            ['Leave Requests', 'bg-primary-fixed', 'text-primary', 'event_available', $pending['leaves'], 'Review leave requests'],
            ['Expense Claims', 'bg-tertiary-fixed', 'text-tertiary', 'receipt_long', $pending['claims'], 'Review claims'],
            ['Activity Reports', 'bg-secondary-container', 'text-secondary', 'assignment', $pending['activity'], 'Review activity reports'],
        ];
        $plural = fn (int $n) => $n !== 1 ? 's' : '';
    @endphp
    <section aria-labelledby="svHeading" class="mb-xl">
        <h2 id="svHeading" class="font-headline-md text-headline-md text-on-surface mb-md flex items-center gap-xs">
            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">manage_accounts</span>
            Supervisor Overview
        </h2>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-md">

            <!-- Pending Approvals Widget -->
            <div class="widget-card" role="region" aria-labelledby="pendingApprovalHeading">
                <div class="widget-header">
                    <div class="flex items-center gap-sm">
                        <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">fact_check</span>
                        <h3 id="pendingApprovalHeading" class="font-headline-md text-headline-md text-on-surface">Pending Approvals</h3>
                    </div>
                    @if ($totalPending > 0)
                    <span class="role-badge supervisor">{{ $totalPending }} pending</span>
                    @else
                    <span class="role-badge staff">All clear</span>
                    @endif
                </div>
                <div class="widget-body flex flex-col">
                    @foreach ($rows as [$label, $bg, $fg, $icon, $count, $aria])
                    <div class="approval-row">
                        <div class="flex items-center gap-sm">
                            <div class="w-9 h-9 rounded-lg {{ $bg }} flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined {{ $fg }} text-[16px]" style="font-variation-settings:'FILL' 1;">{{ $icon }}</span>
                            </div>
                            <div>
                                <p class="font-semibold text-[14px] text-on-surface">{{ $label }}</p>
                                <p class="font-body-md text-body-md text-secondary">
                                    @if ($count == 0)
                                    None pending
                                    @else
                                    {{ $count }} awaiting review
                                    @endif
                                </p>
                            </div>
                        </div>
                        <a href="{{ route('approvals.index') }}" class="flex items-center gap-xs font-label-sm text-label-sm text-primary hover:underline focus:outline-none shrink-0" aria-label="{{ $aria }}">
                            Review <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                        </a>
                    </div>
                    @endforeach
                </div>
            </div>

            <!-- System Alerts Widget -->
            <div class="widget-card" role="region" aria-labelledby="alertsHeading">
                <div class="widget-header">
                    <div class="flex items-center gap-sm">
                        <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">notifications_active</span>
                        <h3 id="alertsHeading" class="font-headline-md text-headline-md text-on-surface">System Alerts</h3>
                    </div>
                </div>
                <div class="widget-body">
                    @if ($totalPending == 0)
                    <div class="flex flex-col items-center justify-center py-xl text-center gap-sm">
                        <span class="material-symbols-outlined text-[52px] text-tertiary" style="font-variation-settings:'FILL' 1;">verified</span>
                        <div>
                            <p class="font-semibold text-on-surface">All Clear</p>
                            <p class="font-body-md text-body-md text-secondary mt-xs">No outstanding alerts at this time. Great work!</p>
                        </div>
                    </div>
                    @else
                    <div class="flex flex-col">
                        @if ($pending['leaves'] > 0)
                        <div class="alert-item">
                            <span class="material-symbols-outlined text-[20px] text-error shrink-0 mt-[2px]" style="font-variation-settings:'FILL' 1;">warning</span>
                            <div>
                                <p class="font-semibold text-[14px] text-on-surface">
                                    {{ $pending['leaves'] }} leave request{{ $plural($pending['leaves']) }} pending
                                </p>
                                <p class="font-body-md text-body-md text-secondary">Employee leave applications require your approval.</p>
                            </div>
                        </div>
                        @endif
                        @if ($pending['claims'] > 0)
                        <div class="alert-item">
                            <span class="material-symbols-outlined text-[20px] text-error shrink-0 mt-[2px]" style="font-variation-settings:'FILL' 1;">warning</span>
                            <div>
                                <p class="font-semibold text-[14px] text-on-surface">
                                    {{ $pending['claims'] }} expense claim{{ $plural($pending['claims']) }} pending
                                </p>
                                <p class="font-body-md text-body-md text-secondary">Expense claims submitted by your team need review.</p>
                            </div>
                        </div>
                        @endif
                        @if ($pending['activity'] > 0)
                        <div class="alert-item">
                            <span class="material-symbols-outlined text-[20px] text-error shrink-0 mt-[2px]" style="font-variation-settings:'FILL' 1;">warning</span>
                            <div>
                                <p class="font-semibold text-[14px] text-on-surface">
                                    {{ $pending['activity'] }} activity report{{ $plural($pending['activity']) }} pending
                                </p>
                                <p class="font-body-md text-body-md text-secondary">Activity reports have been submitted for your review.</p>
                            </div>
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
            </div>

        </div>
    </section>
    @endif

    {{-- The Java page has an HR "Upload Payslip / EA Form" section, but it sits inside HTML comments
         there, so it is never shown. It is not rendered here either (see Issues found in the plan). --}}

    <!-- Activity List Widget -->
    <section aria-labelledby="activityListHeading">
        <h2 id="activityListHeading" class="font-headline-md text-headline-md text-on-surface mb-md flex items-center gap-xs">
            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">event_note</span>
            Team Activity
        </h2>

        <div class="widget-card overflow-hidden">
            <div class="widget-header">
                <div class="flex items-center gap-sm">
                    <h3 class="font-headline-md text-headline-md text-on-surface">Upcoming &amp; Recent Absences</h3>
                </div>
                <span class="font-label-sm text-label-sm text-secondary">{{ $todayStr }}</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse" aria-label="Activity list table">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant">
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Name</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Date</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Day</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Reason Unavailable</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider text-center">Type</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse ($activities as $a)
                        @php
                            $date = $a->activity_date ? \Illuminate\Support\Carbon::parse($a->activity_date) : null;
                            $isLeave = $a->source_type === 'LEAVE';
                        @endphp
                        <tr class="hover:bg-surface-container-lowest transition-colors">
                            <td class="py-sm px-md font-semibold text-[14px] text-on-surface">
                                {{ $a->full_name ?? '—' }}
                            </td>
                            <td class="py-sm px-md font-body-md text-body-md text-secondary whitespace-nowrap">
                                {{ $date ? $date->format('d M Y') : '—' }}
                            </td>
                            <td class="py-sm px-md font-body-md text-body-md text-secondary">
                                {{ $date ? $date->format('l') : '—' }}
                            </td>
                            <td class="py-sm px-md font-body-md text-body-md text-on-surface max-w-xs truncate"
                                title="{{ $a->reason ?? '' }}">
                                {{ $a->reason ?? '—' }}
                            </td>
                            <td class="py-sm px-md text-center">
                                <span class="{{ $isLeave ? 'role-badge staff' : 'role-badge supervisor' }}">{{ $isLeave ? 'Leave' : 'Activity' }}</span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="py-xl text-center">
                                <div class="flex flex-col items-center gap-sm text-secondary">
                                    <span class="material-symbols-outlined text-[48px]" style="font-variation-settings:'FILL' 0;">event_available</span>
                                    <p class="font-semibold text-on-surface">No recent activity</p>
                                    <p class="font-body-md text-body-md">Approved leave and activity reports will appear here.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <footer class="py-md border-t border-outline-variant mt-xl">
        <p class="font-body-md text-body-md text-secondary text-center">
            &copy; {{ $currentYear }} Glosev Corporation &middot; HRMS v2.0
            <span class="mx-xs">&middot;</span>
            <a href="#" class="hover:underline focus:outline-none">Privacy Policy</a>
        </p>
    </footer>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/ai-review.js') }}"></script>
    <script>
        'use strict';

        (function () {
            var toast = document.getElementById('dashToast');
            if (toast) {
                setTimeout(function () {
                    toast.classList.add('toast-hidden');
                }, 6000);
            }
        })();

        // The AI endpoint is built in module 18; until then the request fails and the notice below is shown.
        var aiAnalyticsUrl = @json(url('/api/ai-analytics'));
        var csrfToken = document.querySelector('meta[name="csrf-token"]').content;

        function generateSelfPerformanceReview(forceRefresh) {
            var btn = document.getElementById('btnGenerateSelfReview');
            var btnText = document.getElementById('selfReviewBtnText');
            var icon = document.getElementById('selfReviewIcon');
            var refreshBtn = document.getElementById('btnRefreshSelfReview');
            var refreshIcon = document.getElementById('selfRefreshIcon');
            var loadingEl = document.getElementById('selfAiLoading');
            var resultsEl = document.getElementById('selfAiResultsContainer');
            var errorEl = document.getElementById('selfAiErrorMsg');
            var statusLabel = document.getElementById('selfAiStatusLabel');
            var sourceBadge = document.getElementById('selfAiSourceBadge');

            // Immediately clear previous state before fetching
            var compScoreValEl = document.getElementById('selfComplianceScoreValue');
            var compBarEl = document.getElementById('selfComplianceBar');
            var availScoreValEl = document.getElementById('selfAvailabilityScoreValue');
            var availBarEl = document.getElementById('selfAvailabilityBar');
            var summaryEl = document.getElementById('selfSummaryText');
            if (compScoreValEl) compScoreValEl.innerText = 'Loading...';
            if (compBarEl) compBarEl.style.width = '0%';
            if (availScoreValEl) availScoreValEl.innerText = '...';
            if (availBarEl) availBarEl.style.width = '0%';
            if (summaryEl) summaryEl.innerText = 'Analyzing...';
            clearAiReview('self');

            if (btn) btn.disabled = true;
            if (refreshBtn) refreshBtn.disabled = true;
            if (icon) icon.classList.add('animate-spin');
            if (refreshIcon) refreshIcon.classList.add('animate-spin');
            if (btnText) btnText.textContent = 'Analyzing...';

            if (errorEl) {
                errorEl.classList.add('hidden');
                errorEl.textContent = '';
            }
            if (resultsEl) resultsEl.classList.add('hidden');
            if (loadingEl) loadingEl.classList.remove('hidden');

            var url = aiAnalyticsUrl + '?mode=self' + (forceRefresh ? '&refresh=true' : '') + '&_t=' + Date.now();
            var method = forceRefresh ? 'POST' : 'GET';
            var headers = { 'Accept': 'application/json' };
            if (forceRefresh) headers['X-CSRF-TOKEN'] = csrfToken;

            fetch(url, { method: method, headers: headers, cache: 'no-store' })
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

                    if (loadingEl) loadingEl.classList.add('hidden');
                    if (resultsEl) resultsEl.classList.remove('hidden');
                    if (refreshBtn) refreshBtn.classList.remove('hidden');

                    if (statusLabel) {
                        statusLabel.textContent = d.fromCache ? ('Cached (' + d.generatedAt + ')') : 'Generated just now';
                    }

                    if (sourceBadge) {
                        sourceBadge.classList.remove('hidden');
                        if (d.source === 'GEMINI') {
                            sourceBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border bg-blue-50 text-blue-700 border-blue-200';
                            sourceBadge.textContent = 'Gemini AI';
                        } else {
                            sourceBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border bg-slate-50 text-slate-700 border-slate-200';
                            sourceBadge.textContent = 'Smart Analytics';
                        }
                    }

                    var compScore = (typeof d.compliance_score === 'number') ? d.compliance_score : 100;
                    compScore = Math.max(0, Math.min(100, compScore));
                    var compGrade = d.compliance_grade || (compScore >= 90 ? 'A' : (compScore >= 80 ? 'B' : (compScore >= 70 ? 'C' : (compScore >= 60 ? 'D' : 'F'))));
                    var compScoreEl = document.getElementById('selfComplianceScoreValue');
                    var compGradeEl = document.getElementById('selfComplianceGradeBadge');
                    var compBarEl2 = document.getElementById('selfComplianceBar');
                    var compDetailEl = document.getElementById('selfComplianceDetail');
                    if (compScoreEl) compScoreEl.textContent = compScore + '/100';
                    if (compBarEl2) {
                        compBarEl2.style.width = compScore + '%';
                        compBarEl2.className = (compScore >= 90 ? 'bg-emerald-600' : (compScore >= 75 ? 'bg-amber-500' : 'bg-rose-600')) + ' h-2 rounded transition-all duration-500';
                    }
                    if (compGradeEl) {
                        compGradeEl.textContent = 'Grade ' + compGrade;
                        if (compScore >= 90) {
                            compGradeEl.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-700';
                        } else if (compScore >= 75) {
                            compGradeEl.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-amber-100 text-amber-700';
                        } else {
                            compGradeEl.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-rose-100 text-rose-700';
                        }
                    }
                    if (compDetailEl) {
                        var incAdv = d.incomplete_cash_advances || 0;
                        var autoMc = d.auto_converted_mc_count || 0;
                        var attInf = d.attendance_infractions_count || 0;
                        if (incAdv === 0 && autoMc === 0 && attInf === 0) {
                            compDetailEl.textContent = '0 protocol infractions · All receipts & punch-ins verified';
                        } else {
                            compDetailEl.textContent = 'Deductions: ' + incAdv + ' Incomplete Cash Adv, ' + autoMc + ' Auto-MC, ' + attInf + ' Late/Missed Punch';
                        }
                    }

                    var availScore = (typeof d.availability_score === 'number') ? d.availability_score : ((typeof d.workload_score === 'number') ? d.workload_score : 75);
                    availScore = Math.max(0, Math.min(100, availScore));
                    var engLevel = d.engagement_level || 'Consistent Availability';
                    var availScoreEl = document.getElementById('selfAvailabilityScoreValue');
                    var availBarEl2 = document.getElementById('selfAvailabilityBar');
                    var engBadge = document.getElementById('selfEngagementBadge');
                    var availDetailEl = document.getElementById('selfAvailabilityDetail');
                    if (availScoreEl) availScoreEl.textContent = availScore + '%';
                    if (availBarEl2) availBarEl2.style.width = availScore + '%';
                    if (engBadge) {
                        engBadge.textContent = engLevel;
                        if (engLevel.toUpperCase().indexOf('HIGHLY ENGAGED') !== -1 || engLevel.toUpperCase().indexOf('HIGH AVAILABILITY') !== -1) {
                            engBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-700';
                        } else if (engLevel.toUpperCase().indexOf('LOW AVAILABILITY') !== -1 || engLevel.toUpperCase().indexOf('DISRUPTION') !== -1) {
                            engBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-amber-100 text-amber-700';
                        } else {
                            engBadge.className = 'px-3 py-1 rounded-full text-xs font-bold uppercase bg-blue-100 text-blue-700';
                        }
                    }
                    if (availDetailEl) {
                        var otHrs = (typeof d.total_ot_hours === 'number') ? d.total_ot_hours.toFixed(1) : '0.0';
                        var perfDays = d.perfect_attendance_days || 0;
                        var unpRatio = (typeof d.unplanned_leave_ratio === 'number') ? d.unplanned_leave_ratio.toFixed(1) : '0.0';
                        availDetailEl.textContent = 'Net OT: ' + otHrs + 'h · Perfect Attendance: ' + perfDays + 'd · Unplanned Leave: ' + unpRatio + '%';
                    }

                    var summaryEl2 = document.getElementById('selfSummaryText');
                    if (summaryEl2) {
                        summaryEl2.textContent = d.summary || d.executiveSummary || 'No summary available.';
                    }

                    renderAiReview(d, 'self');
                })
                .catch(function(err) {
                    if (loadingEl) loadingEl.classList.add('hidden');
                    if (errorEl) {
                        errorEl.className = 'mt-3 text-xs px-3 py-2 rounded-lg border bg-rose-50 border-rose-200 text-rose-800 block';
                        errorEl.textContent = 'Could not generate performance review: ' + (err.message || 'Network error');
                    }
                })
                .finally(function() {
                    if (btn) btn.disabled = false;
                    if (refreshBtn) refreshBtn.disabled = false;
                    if (icon) icon.classList.remove('animate-spin');
                    if (refreshIcon) refreshIcon.classList.remove('animate-spin');
                    if (btnText) btnText.textContent = 'Generate My Performance Review';
                });
        }

        function dismissNotification(id) {
            const notifBox = document.getElementById('notif-' + id);
            if (notifBox) {
                notifBox.style.opacity = '0';
                setTimeout(() => notifBox.remove(), 300);
            }

            fetch(document.querySelector('meta[name="notification-ack-url"]').content, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrfToken },
                body: 'id=' + id
            }).catch(err => console.error("Failed to acknowledge notification", err));
        }
    </script>
@endpush
