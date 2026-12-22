{{-- Replaces: hrms-java/HRMS/web/admin/dashboard.jsp. Tidied on request (2026-12-22): counts and to-dos only; the staff table
     and the single payslip upload moved to the Users page (admin/user-management.blade.php). --}}
@extends('layouts.admin')

@php
    $leaveCount = $ceoPendingLeaves->count();
    $claimCount = $ceoPendingClaims->count();
    $tripCount = $ceoPendingActivities->count();
    $name = $adminUser?->username ?? 'Admin';
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

    // [label, value, note, icon, icon colours, link]
    $cards = [
        ['Total employees', $totalEmployees, 'All staff accounts', 'group', 'bg-red-50 text-primary', route('admin.users.index')],
        ['Active accounts', $activeCount, 'Can sign in', 'check_circle', 'bg-emerald-50 text-emerald-600', route('admin.users.index')],
        ['Disabled accounts', $disabledCount, 'Access switched off', 'block', 'bg-red-50 text-red-600', route('admin.users.index')],
        $isSuperAdmin
            ? ['Pending activations', $pendingActivations, 'Registrations awaiting approval', 'how_to_reg', $pendingActivations > 0 ? 'bg-amber-50 text-amber-600' : 'bg-gray-100 text-gray-500', route('admin.activations')]
            : ['CEO approvals pending', $totalCeoPending, $leaveCount.' leave · '.$claimCount.' claims · '.$tripCount.' trips', 'verified_user', $totalCeoPending > 0 ? 'bg-amber-50 text-amber-600' : 'bg-gray-100 text-gray-500', route('admin.approvals.index')],
    ];

    // [label, description, icon, link, id]
    $shortcuts = $isSuperAdmin ? [
        ['User Management', 'Enable or disable staff accounts', 'group', route('admin.users.index'), null],
        ['Audit & Amendments', 'Correct attendance, leave, claims and trips', 'edit_note', url('/admin/audit-amendments'), null],
        ['Manage Leave', 'Public holidays and leave quotas', 'event_available', route('admin.leave.manage'), null],
        ['Global History & Reports', 'Company-wide records and PDF exports', 'history', url('/superadmin/history'), null],
    ] : [
        ['Employee Directory', 'Staff accounts, and one-off payslips', 'group', route('admin.users.index'), null],
        ['Upload Payslips', 'Send payslips or EA forms to many staff at once', 'upload_file', url('/UploadPayslips'), null],
        ['Executive Approvals', 'Leave, claims and trips from the CEO', 'verified_user', route('admin.approvals.index'), null],
        ['Performance Summary', 'Staff performance overview', 'monitoring', url('/admin/performance'), null],
    ];
@endphp

@section('content')
@include('partials.admin.toast', ['toastMsg' => $adminError ?? $adminSuccess, 'toastType' => $adminError !== null ? 'error' : 'success'])

<div class="max-w-7xl mx-auto">
    <x-admin.page-header :title="$greeting.', '.$name" icon="space_dashboard"
        :subtitle="$isSuperAdmin ? 'Here is what needs your attention across Glosev HRMS today.' : 'Here are the CEO requests and payroll tasks waiting for you.'" />

    <!-- Counts -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
        @foreach ($cards as [$label, $value, $note, $icon, $iconCss, $href])
        <a href="{{ $href }}" class="adm-kpi stat-card">
            <div class="flex items-start justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">{{ $label }}</p>
                <span class="w-8 h-8 rounded-lg {{ $iconCss }} flex items-center justify-center flex-shrink-0">
                    <span class="material-symbols-outlined icon-filled text-[18px]">{{ $icon }}</span>
                </span>
            </div>
            <p class="mt-1 text-2xl font-extrabold text-gray-900">{{ $value }}</p>
            <p class="mt-0.5 text-[11px] text-gray-400">{{ $note }}</p>
        </a>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Needs your attention -->
        <section class="lg:col-span-2 adm-card overflow-hidden" aria-labelledby="attentionHeading">
            <div class="adm-card-header">
                <h2 id="attentionHeading" class="adm-card-title flex-1 flex items-center gap-2"><span class="material-symbols-outlined icon-filled text-primary text-[20px]" aria-hidden="true">notifications_active</span>Needs your attention</h2>
                @if ($isSuperAdmin)
                <a href="{{ route('admin.activations') }}" class="text-xs font-bold text-primary hover:underline">View all activations</a>
                @endif
            </div>

            @if ($isSuperAdmin)
                @if ($registrations->isEmpty())
                <div class="px-5 py-12 text-center">
                    <span class="material-symbols-outlined icon-filled text-[40px] text-emerald-500">task_alt</span>
                    <p class="mt-2 text-sm font-medium text-gray-900">You're all caught up</p>
                    <p class="text-sm text-gray-500">No new registrations are waiting.</p>
                </div>
                @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($registrations as $emp)
                    <li class="flex flex-wrap items-center gap-3 px-5 py-3.5">
                        <div class="adm-avatar">{{ strtoupper(mb_substr((string) $emp->full_name, 0, 1)) }}</div>
                        <div class="flex-1 min-w-[12rem]">
                            <p class="text-sm font-bold text-gray-900">{{ $emp->full_name }}
                                <span class="adm-badge {{ $emp->registration === 'CODE_SENT' ? 'adm-badge-blue' : 'adm-badge-amber' }} ml-1">{{ $emp->registration === 'CODE_SENT' ? 'Code sent' : 'Awaiting approval' }}</span>
                            </p>
                            <p class="text-xs text-gray-500">{{ $emp->email }} · {{ $emp->dept_name ?? 'No department' }} · {{ $emp->role_name ?? '—' }}
                                @if ($emp->created_at) · registered {{ \Illuminate\Support\Carbon::parse($emp->created_at)->diffForHumans() }}@endif
                            </p>
                        </div>
                        @include('admin._approve-registration', ['returnUrl' => route('admin.dashboard')])
                    </li>
                    @endforeach
                </ul>
                @endif
            @else
                <div id="ceo-approvals-summary" class="p-5">
                    <div class="flex items-start gap-4">
                        <span class="w-10 h-10 rounded-lg {{ $totalCeoPending > 0 ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined icon-filled text-[22px]">{{ $totalCeoPending > 0 ? 'pending_actions' : 'task_alt' }}</span>
                        </span>
                        <div class="flex-1">
                            <h3 class="text-sm font-semibold text-gray-900">Executive Approvals &mdash; CEO queue</h3>
                            <p class="text-sm text-gray-500 mt-0.5">
                                @if ($totalCeoPending > 0)
                                    {{ $totalCeoPending }} application(s) from the CEO wait for your decision.
                                @else
                                    All CEO leave requests, expense claims and outstation trips have been processed.
                                @endif
                            </p>
                            <dl class="grid grid-cols-3 gap-3 mt-4 max-w-md">
                                @foreach ([['Leave', $leaveCount], ['Claims', $claimCount], ['Trips', $tripCount]] as [$label, $n])
                                <div class="rounded-lg bg-gray-50 border border-gray-200 px-3 py-2">
                                    <dt class="text-xs text-gray-500">{{ $label }}</dt>
                                    <dd class="text-lg font-semibold text-gray-900">{{ $n }}</dd>
                                </div>
                                @endforeach
                            </dl>
                            <a href="{{ route('admin.approvals.index') }}" id="reviewExecutiveApprovalsBtn"
                               class="adm-btn {{ $totalCeoPending > 0 ? 'adm-btn-primary' : 'adm-btn-secondary' }} mt-4">
                                Review Executive Approvals
                                <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                            </a>
                        </div>
                    </div>
                </div>
            @endif
        </section>

        <!-- Shortcuts -->
        <section class="adm-card overflow-hidden" aria-labelledby="shortcutsHeading">
            <div class="adm-card-header">
                <h2 id="shortcutsHeading" class="adm-card-title flex items-center gap-2"><span class="material-symbols-outlined icon-filled text-primary text-[20px]" aria-hidden="true">bolt</span>{{ $isSuperAdmin ? 'System Governance' : 'HR Operations' }}</h2>
            </div>
            <ul class="divide-y divide-gray-100">
                @foreach ($shortcuts as [$label, $text, $icon, $href])
                <li>
                    <a href="{{ $href }}" class="flex items-center gap-3 px-5 py-3.5 no-underline hover:bg-gray-50 group">
                        <span class="w-9 h-9 rounded-lg bg-red-50 text-primary group-hover:bg-primary group-hover:text-white flex items-center justify-center flex-shrink-0 transition-colors">
                            <span class="material-symbols-outlined text-[20px]">{{ $icon }}</span>
                        </span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm font-bold text-gray-900">{{ $label }}</span>
                            <span class="block text-xs text-gray-500 truncate">{{ $text }}</span>
                        </span>
                        <span class="material-symbols-outlined text-[18px] text-gray-300 group-hover:text-gray-500">chevron_right</span>
                    </a>
                </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
@endsection
