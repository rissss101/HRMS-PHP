{{-- Replaces: hrms-java/HRMS/web/components/sidebar.jsp --}}
@php
    $user = auth('web')->user();
    // Changed on request (2026-12-30): the menu follows the signed-in staff account only. Admin rights count only when
    // this account is itself a Superadmin (staff login), never because an admin is signed in somewhere else.
    $admin = session(\App\Services\AdminContext::VIA_STAFF) ? app(\App\Services\AdminContext::class)->current() : null;
    $role = $user?->roleName();
    $dept = $user?->sessionDepartment();
    $uri = '/'.request()->path();
    $ends = fn (string ...$suffixes) => \Illuminate\Support\Str::endsWith($uri, $suffixes);
    $activeClass = 'bg-red-50 text-primary border-l-4 border-primary font-bold';
    $inactiveClass = 'text-gray-500 hover:bg-gray-100 hover:text-gray-900 border-l-4 border-transparent';
    $baseClass = 'flex items-center gap-sm px-md py-sm text-sm transition-colors no-underline';
    $totalPending = $totalPending ?? 0;
@endphp
<aside class="glosev-sidebar bg-gray-50 border-r border-gray-200" id="sidebar" aria-label="Main navigation">

                <!-- Brand Header -->
                <div class="flex items-center px-lg border-b border-outline-variant h-16 shrink-0">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-xs focus:outline-none" title="Dashboard">
                        <img src="{{ asset('assets/img/Glosev-logo.png') }}" 
                             alt="Glosev HRMS Logo" 
                             class="h-10 w-auto object-contain transform scale-[4] origin-left -translate-x-4 drop-shadow-md" />
                    </a>
                </div>

                <!-- Navigation Links -->
                <nav class="flex-1 overflow-y-auto py-md px-sm flex flex-col gap-[2px]" aria-label="Sidebar navigation">
                    <p class="font-label-sm text-label-sm text-secondary px-md mb-xs mt-xs tracking-widest uppercase">
                        Main</p>

                    <a href="{{ route('dashboard') }}" 
                       class="{{ $baseClass }} {{ $ends('/dashboard', '/dashboard.jsp') ? $activeClass : $inactiveClass }}"
                       id="nav-dashboard">
                        <span class="material-symbols-outlined nav-icon"
                            style="font-variation-settings:'FILL' 1;">dashboard</span>
                        Dashboard
                    </a>
                    <a href="{{ route('attendance.index') }}" 
                       class="{{ $baseClass }} {{ $ends('/attendance', '/Attendance', 'attendance.jsp') ? $activeClass : $inactiveClass }}" id="nav-attendance">
                        <span class="material-symbols-outlined nav-icon">schedule</span>
                        Attendance
                    </a>
                    <a href="{{ route('leave.index') }}" 
                       class="{{ $baseClass }} {{ $ends('/Leave', '/leave', 'leave.jsp') ? $activeClass : $inactiveClass }}" id="nav-leave">
                        <span class="material-symbols-outlined nav-icon">event_available</span>
                        Leave
                    </a>
                    <a href="{{ route('claim.index') }}" 
                       class="{{ $baseClass }} {{ $ends('/Claims', '/claims', '/Claim', '/claim', 'claim.jsp', 'claims.jsp') ? $activeClass : $inactiveClass }}" id="nav-claims">
                        <span class="material-symbols-outlined nav-icon">receipt_long</span>
                        Claims
                    </a>
                    <a href="{{ route('activity.index') }}" 
                       class="{{ $baseClass }} {{ $ends('/Activity', '/activity', 'activity.jsp') ? $activeClass : $inactiveClass }}" id="nav-activity">
                        <span class="material-symbols-outlined nav-icon">assignment</span>
                        Activity
                    </a>
                    <a href="{{ url('/Payroll') }}" class="{{ $baseClass }} {{ $ends('/Payroll', '/my-payroll') || str_contains($uri, 'payroll') ? $activeClass : $inactiveClass }}" id="nav-payslips-self">
                        <span class="material-symbols-outlined nav-icon">account_balance_wallet</span>
                        Payroll
                    </a>
                    <!-- <a href="{{ route('profile.show') }}" 
                       class="{{ $baseClass }} {{ $ends('/profile', '/Profile', 'profile.jsp') ? $activeClass : $inactiveClass }}" id="nav-profile">
                        <span class="material-symbols-outlined nav-icon">manage_accounts</span>
                        My Profile
                    </a> -->

                    <!-- Supervisor/Management-only section -->
                    @if ((int) $user?->role_id === 2 || in_array($role, ['HOD', 'CEO', 'Boss', 'CEO/Boss', 'Super Admin'], true))
                        <p
                            class="font-label-sm text-label-sm text-secondary px-md mb-xs mt-lg tracking-widest uppercase">
                            Management</p>
                        <a href="{{ route('approvals.index') }}" 
                           class="{{ $baseClass }} {{ $ends('/approvals', '/ApprovalController', 'supervisor_approvals.jsp') ? $activeClass : $inactiveClass }}"
                           id="nav-approvals">
                            <span class="material-symbols-outlined nav-icon"
                                 style="font-variation-settings:'FILL' 1;">fact_check</span>
                            Approvals
                            @if ($totalPending > 0)
                                <span
                                    class="ml-auto w-5 h-5 rounded-full bg-error text-on-error text-[11px] font-bold flex items-center justify-center shrink-0">
                                    {{ $totalPending > 9 ? '9+' : $totalPending }}
                                </span>
                            @endif
                        </a>
                        <a href="{{ url('/team') }}"
                           class="{{ $baseClass }} {{ $ends('/team') ? $activeClass : $inactiveClass }}"
                           id="nav-team">
                            <span class="material-symbols-outlined nav-icon">group</span>
                            Team
                        </a>
                        {{-- Admins only since 2026-12-28 (on request): not for the CEO and HODs --}}
                        @if (app(\App\Services\PerformanceService::class)->mayView($admin, $user))
                        <a href="{{ route('admin.performance') }}"
                           class="{{ $baseClass }} {{ $ends('/admin/performance') ? $activeClass : $inactiveClass }}"
                           id="nav-performance">
                            <span class="material-symbols-outlined nav-icon">monitoring</span>
                            Performance Summary
                        </a>
                        @endif
                        @if ($role === 'Super Admin' || $admin)
                            <a href="{{ url('/superadmin/history') }}"
                               class="{{ $baseClass }} {{ str_contains($uri, 'superadmin/history') || str_contains($uri, 'superadmin_history') ? $activeClass : $inactiveClass }}"
                               id="nav-superadmin-history">
                                <span class="material-symbols-outlined nav-icon">history</span>
                                Global History
                            </a>
                        @endif
                    @endif

                    <!-- HR-only section -->
                     @if ((int) $user?->role_id === 3 || in_array($role, ['HR', 'SUPERADMIN', 'HR Admin'], true) || $dept === 'HR')
                        <p
                            class="font-label-sm text-label-sm text-secondary px-md mb-xs mt-lg tracking-widest uppercase">
                            HR Tools</p>
                        <a href="{{ url('/HrDirectory') }}" 
                           class="{{ $baseClass }} {{ $ends('/HrDirectory', '/EmployeeDirectory', 'hr_directory.jsp') ? $activeClass : $inactiveClass }}"
                           id="nav-employees">
                            <span class="material-symbols-outlined nav-icon">people</span>
                            Employee Directory
                        </a>
                    @endif

                    <!-- Finance Section -->
                    @if ($user?->isFinance() && ! $user->isSuperadmin() && ! session(\App\Services\AdminContext::VIA_STAFF))
                        <p class="font-label-sm text-label-sm text-secondary px-md mb-xs mt-lg tracking-widest uppercase">
                            Finance</p>
                        @php($isPayoutActive = str_contains($uri, 'payout') || ($activePage ?? '') === 'payouts' || ($pageTitle ?? '') === 'Finance Payouts')
                        <a href="{{ url('/finance/payouts') }}"
                           class="{{ $baseClass }} {{ $isPayoutActive ? 'bg-red-50 text-red-700 border-l-4 border-primary font-bold' : $inactiveClass }}"
                           id="nav-finance-payouts">
                            <span class="material-symbols-outlined nav-icon {{ $isPayoutActive ? 'text-red-700' : '' }}" style="font-variation-settings:'FILL' 1;">payments</span>
                            Finance Payouts
                        </a>
                    @endif
                </nav>

                <!-- Bottom user profile strip -->
                <div class="shrink-0 px-sm py-sm border-t border-outline-variant">
                    <a href="{{ route('profile.show') }}"
                        class="flex items-center gap-sm px-sm py-xs rounded-lg hover:bg-surface-container-low transition-colors no-underline">
                        <div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center shrink-0">
                            <span class="text-on-primary font-bold text-[13px]">
                                {{ $user?->full_name ? mb_strtoupper(mb_substr($user->full_name, 0, 1)) : '?' }}
                            </span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-[13px] text-on-surface truncate">
                                {{ $user?->full_name }}</p>
                            @if (in_array($role, ['CEO', 'Boss', 'CEO/Boss'], true))
                                    <span class="text-[11px] bg-surface-container-high text-secondary px-2 py-0.5 rounded-full w-fit inline-block mt-1">
                                        Management
                                    </span>
                                @else
                                    <span class="text-[11px] bg-surface-container-high text-secondary px-2 py-0.5 rounded-full w-fit inline-block mt-1">
                                        {{ $dept ?: 'General' }}
                                    </span>
                                @endif
                        </div>
                        <span class="material-symbols-outlined text-secondary text-[16px] shrink-0">chevron_right</span>
                    </a>
                </div>
            </aside>