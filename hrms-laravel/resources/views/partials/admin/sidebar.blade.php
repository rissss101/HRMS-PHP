{{-- Replaces: hrms-java/HRMS/web/admin/components/sidebar.jsp. Tidied on request (2026-12-22): grouped menu, every item highlights its own page. --}}
@php
    $adminUser = app(\App\Services\AdminContext::class)->current();
    $adminUsername = $adminUser?->username ?? 'Admin';
    $adminRole = $adminUser?->admin_role ?? 'App Admin';
    $isSuperAdmin = $adminUser?->isSuperadmin() || in_array(strtolower($adminRole), ['superadmin', 'super admin', 'app admin'], true);
    if (empty($activePage)) {
        $uri = request()->path();
        $activePage = str_contains($uri, 'UploadPayslips') || str_contains($uri, 'upload_payslips') ? 'upload_payslips' : 'dashboard';
    }
    $totalEmployees = $totalEmployees ?? \App\Models\User::count();
    $pendingActivations = $pendingActivations ?? app(\App\Services\AdminService::class)->pendingActivations();
    // CEO pending counts are passed in by the approvals page (module 8b).
    $totalCeoPending = $isSuperAdmin ? 0 : ($totalCeoPending ?? 0);

    // [id, href, icon, label, pages that light it up, badge, badge colour]
    $groups = $isSuperAdmin ? [
        'Overview' => [
            ['nav-dashboard', route('admin.dashboard'), 'space_dashboard', 'Dashboard', ['dashboard'], null, null],
        ],
        'People' => [
            ['nav-user-management', route('admin.users.index'), 'group', 'User Management', ['user_management', 'employees'], $totalEmployees, 'bg-gray-200 text-gray-700'],
            ['nav-activations', route('admin.activations'), 'how_to_reg', 'Activations', ['activations'], $pendingActivations ?: null, 'bg-amber-100 text-amber-800'],
        ],
        'Records' => [
            ['nav-audit-amendments', url('/admin/audit-amendments'), 'edit_note', 'Audit & Amendments', ['approvals', 'amendments'], null, null],
            ['nav-manage-leave', route('admin.leave.manage'), 'event_available', 'Manage Leave', ['manage_leave'], null, null],
        ],
        'Reports' => [
            ['nav-global-history', url('/superadmin/history'), 'history', 'Global History & Reports', ['history'], null, null],
            ['nav-performance', url('/admin/performance'), 'monitoring', 'Performance Summary', ['performance'], null, null],
        ],
    ] : [
        'Overview' => [
            ['nav-dashboard', route('admin.dashboard'), 'space_dashboard', 'Dashboard', ['dashboard'], null, null],
        ],
        'People' => [
            ['nav-employees', route('admin.users.index'), 'group', 'Employee Directory', ['user_management', 'employees'], $totalEmployees, 'bg-gray-200 text-gray-700'],
        ],
        'HR Operations' => [
            ['nav-upload-payslips', url('/UploadPayslips'), 'upload_file', 'Upload Payslips', ['upload_payslips'], null, null],
            ['nav-ceo-approvals', url('/admin/approvals'), 'verified_user', 'Executive Approvals', ['approvals'], $totalCeoPending ?: null, 'bg-amber-100 text-amber-800'],
        ],
        'Reports' => [
            ['nav-performance', url('/admin/performance'), 'monitoring', 'Performance Summary', ['performance'], null, null],
        ],
    ];
    $initials = strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $adminUsername) ?: 'A', 0, 2));
@endphp
<style>
    /* Phones: the sidebar slides in over the page (opened by the menu button, see assets/js/mobile-nav.js) */
    @media (max-width: 767px) {
        #sidebar.admin-sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; z-index: 40;
            width: 256px; max-width: 85vw; min-width: 0;
            transform: translateX(-100%);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        #sidebar.admin-sidebar.open { transform: translateX(0); box-shadow: 4px 0 24px rgba(0,0,0,0.12); }
    }
</style>

<aside id="sidebar" class="admin-sidebar w-sidebar flex-shrink-0 bg-white border-r border-gray-200 flex flex-col h-full overflow-y-auto"
       role="navigation" aria-label="Admin Navigation">

    <!-- Brand -->
    {{-- Same logo and sizing as the staff sidebar (partials/sidebar.blade.php); the portal name is in the top bar. --}}
    <div class="flex items-center px-5 h-16 border-b border-gray-200 shrink-0 overflow-hidden">
        <a href="{{ route('admin.dashboard') }}" class="flex items-center focus:outline-none" title="Dashboard" id="adminBrandLogo">
            <img src="{{ asset('assets/img/Glosev-logo.png') }}" alt="Glosev HRMS Logo"
                 class="h-10 w-auto object-contain transform scale-[4] origin-left -translate-x-4 drop-shadow-md" />
        </a>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 px-3 py-4 flex flex-col gap-5">
        @foreach ($groups as $heading => $items)
        <div>
            <p class="px-3 mb-1.5 text-[11px] font-semibold text-gray-400 uppercase tracking-wider">{{ $heading }}</p>
            <div class="flex flex-col gap-0.5">
                @foreach ($items as [$id, $href, $icon, $label, $pages, $badge, $badgeCss])
                @php $on = in_array($activePage, $pages, true); @endphp
                <a href="{{ $href }}" id="{{ $id }}" @if ($on) aria-current="page" @endif
                   class="group flex items-center gap-3 px-3 py-2 rounded-lg text-sm no-underline transition-colors
                          {{ $on ? 'bg-red-50 text-primary font-semibold' : 'text-gray-600 font-medium hover:bg-gray-100 hover:text-gray-900' }}">
                    <span class="material-symbols-outlined text-[20px] {{ $on ? 'icon-filled text-primary' : 'text-gray-400 group-hover:text-gray-600' }}">{{ $icon }}</span>
                    <span class="flex-1 truncate">{{ $label }}</span>
                    @if ($badge !== null)
                    <span class="nav-badge px-1.5 py-1 rounded-full {{ $badgeCss }}">{{ $badge }}</span>
                    @endif
                </a>
                @endforeach
            </div>
        </div>
        @endforeach
    </nav>

    <!-- Signed-in admin and sign out -->
    <div class="p-3 border-t border-gray-200 shrink-0">
        <div class="flex items-center gap-3 px-2 py-2">
            {{-- The name opens My Profile (new on request, 28 Dec 2026). --}}
            <a href="{{ route('admin.profile') }}" id="nav-my-profile" title="My Profile" @if ($activePage === 'profile') aria-current="page" @endif
               class="group min-w-0 flex-1 flex items-center gap-3 -m-1 p-1 rounded-lg no-underline transition-colors {{ $activePage === 'profile' ? 'bg-red-50' : 'hover:bg-gray-100' }}">
                <span class="w-9 h-9 rounded-full bg-primary/10 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">{{ $initials }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-gray-900 truncate">{{ $adminUsername }}</span>
                    <span class="block text-xs text-gray-500 truncate">{{ $adminRole }}</span>
                    <span class="block text-xs font-medium text-primary group-hover:underline">My Profile</span>
                </span>
            </a>

            <form method="POST" action="{{ route('admin.logout') }}" class="m-0">
                @csrf
                <button type="submit" id="adminLogoutBtn" title="Sign Out" aria-label="Sign Out"
                        class="p-2 rounded-lg text-gray-500 hover:text-primary hover:bg-red-50 transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[20px]">logout</span>
                </button>
            </form>
        </div>
    </div>
</aside>
