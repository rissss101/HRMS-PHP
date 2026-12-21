{{-- Replaces: hrms-java/HRMS/web/admin/components/sidebar.jsp --}}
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
@endphp
<style>
    .w-sidebar { width: 260px; min-width: 260px; }
    .nav-active { border-left: 3px solid #b7131a; }
    .nav-inactive { border-left: 3px solid transparent; }
    .nav-badge { font-size: 10px; font-weight: 700; min-width: 18px; line-height: 1; }
    /* Phones: the sidebar slides in over the page (opened by the menu button, see assets/js/mobile-nav.js) */
    @media (max-width: 767px) {
        #sidebar.admin-sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; z-index: 40;
            width: 260px; max-width: 85vw; min-width: 0;
            transform: translateX(-100%);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        #sidebar.admin-sidebar.open { transform: translateX(0); box-shadow: 4px 0 24px rgba(0,0,0,0.12); }
    }
</style>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ADMIN SIDEBAR
═══════════════════════════════════════════════════════════════════════════ -->
<aside id="sidebar" class="admin-sidebar w-sidebar flex-shrink-0 bg-gray-50 border-r border-gray-200 flex flex-col h-full overflow-y-auto"
       role="navigation" aria-label="Admin Navigation">

    <!-- Brand -->
    <div class="flex items-center gap-3 px-5 py-4 border-b border-gray-200 h-16 shrink-0">
        <div class="w-8 h-8 rounded-lg bg-primary flex items-center justify-center flex-shrink-0 shadow-sm">
            <span class="material-symbols-outlined icon-filled text-white text-lg">admin_panel_settings</span>
        </div>
        <div>
            <p class="text-sm font-bold text-gray-900 leading-tight">Glosev HRMS</p>
            <p class="text-xs text-gray-400 mt-0.5">{{ $isSuperAdmin ? "Superadmin Console" : "HR Admin Portal" }}</p>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 px-3 py-4 flex flex-col gap-0.5">

        <!-- Section: Overview -->
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest px-3 pb-1.5 pt-1">Overview</p>

        <a href="{{ url('/') }}/admin/dashboard"
           id="nav-dashboard"
           class="{{ $activePage === 'dashboard' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'dashboard' ? "icon-filled text-primary" : "" }} text-[18px]">dashboard</span>
            Dashboard
        </a>

        <!-- Section: Management -->
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest px-3 pb-1.5 pt-4">{{ $isSuperAdmin ? "System Governance" : "HR Operations" }}</p>

        @if ($isSuperAdmin)
        <!-- Superadmin: User Management (with Enable/Disable controls) -->
        <a href="{{ url('/') }}/admin/dashboard"
           id="nav-user-management"
           class="{{ $activePage === 'user_management' || $activePage === 'employees' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'user_management' || $activePage === 'employees' ? "icon-filled text-primary" : "" }} text-[18px]">manage_accounts</span>
            User Management
            <span class="nav-badge ml-auto bg-primary text-white px-2 py-0.5 rounded-full">{{ $totalEmployees }}</span>
        </a>

        <!-- Superadmin: Audit & Amendments (correction tools) -->
        <a href="{{ url('/') }}/admin/approvals?category=attendance&status=ALL"
           id="nav-audit-amendments"
           class="{{ $activePage === 'approvals' || $activePage === 'amendments' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'approvals' || $activePage === 'amendments' ? "icon-filled text-primary" : "" }} text-[18px]">edit_note</span>
            Audit &amp; Amendments
        </a>

        <!-- Superadmin: Manage Leave (public holidays) -->
        <a href="{{ route('admin.leave.manage') }}"
           id="nav-manage-leave"
           class="{{ $activePage === 'manage_leave' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'manage_leave' ? "icon-filled text-primary" : "" }} text-[18px]">event_available</span>
            Manage Leave
        </a>

        <!-- Superadmin: Global History & PDF Reports -->
        <a href="{{ url('/') }}/superadmin/history"
           id="nav-global-history"
           class="{{ $activePage === 'history' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'history' ? "icon-filled text-primary" : "" }} text-[18px]">history</span>
            Global History &amp; Reports
        </a>

        <!-- Superadmin: new registrations to approve (listed first on the user management page) -->
        <a href="{{ route('admin.users.index') }}" id="nav-activations"
           class="nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline">
            <span class="material-symbols-outlined text-[18px]">how_to_reg</span>
            Activations
            @if ($pendingActivations > 0)
            <span class="nav-badge ml-auto bg-amber-400 text-white px-2 py-0.5 rounded-full">{{ $pendingActivations }}</span>
            @endif
        </a>
        @else
        <!-- HR Admin: View-only Employee Directory -->
        <a href="{{ url('/') }}/admin/dashboard"
           id="nav-employees"
           class="{{ $activePage === 'employees' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'employees' ? "icon-filled text-primary" : "" }} text-[18px]">people</span>
            Employee Directory
            <span class="nav-badge ml-auto bg-primary text-white px-2 py-0.5 rounded-full">{{ $totalEmployees }}</span>
        </a>

        <!-- HR Admin: Upload Payslips -->
        <a href="{{ url('/') }}/UploadPayslips"
           id="nav-upload-payslips"
           class="{{ $activePage === 'upload_payslips' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'upload_payslips' ? "icon-filled text-primary" : "" }} text-[18px]">upload_file</span>
            Upload Payslips
        </a>

        <!-- HR Admin: Executive Approvals (CEO requests) -->
        <a href="{{ url('/') }}/admin/approvals"
           id="nav-ceo-approvals"
           class="{{ $activePage === 'approvals' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'approvals' ? "icon-filled text-primary" : "" }} text-[18px]">verified_user</span>
            Executive Approvals
            @if ($totalCeoPending > 0)
            <span class="nav-badge ml-auto bg-amber-500 text-white px-2 py-0.5 rounded-full">{{ $totalCeoPending }}</span>
            @endif
        </a>
        @endif
        
        <!-- Section: Analytics (HR Admin & Superadmin) -->
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest px-3 pb-1.5 pt-4">Analytics</p>
        <a href="{{ url('/') }}/admin/performance"
           id="nav-performance"
           class="{{ $activePage === 'performance' ? "nav-active flex items-center gap-2.5 px-3 py-2.5 rounded-lg bg-red-50 text-primary font-semibold text-sm no-underline" : "nav-inactive flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-gray-600 hover:bg-gray-50 hover:text-gray-900 font-medium text-sm no-underline" }}">
            <span class="material-symbols-outlined {{ $activePage === 'performance' ? "icon-filled text-primary" : "" }} text-[18px]">monitoring</span>
            Summary
        </a>

            </nav>

    <!-- Footer: Admin badge + logout -->
    <div class="px-3 pb-4 border-t border-gray-200 pt-3 shrink-0">
        <!-- Admin identity card -->
        <div class="flex items-center gap-3 px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl mb-2">
            <div class="w-8 h-8 rounded-lg bg-primary/10 flex items-center justify-center flex-shrink-0">
                <span class="material-symbols-outlined icon-filled text-primary text-[16px]">manage_accounts</span>
            </div>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900 truncate">{{ $adminUsername }}</p>
                <p class="text-xs text-gray-400">{{ $adminRole }}</p>
            </div>
        </div>
        <!-- Logout -->
        <form method="POST" action="{{ route('admin.logout') }}">
        @csrf
        <button type="submit" id="adminLogoutBtn"
           class="flex items-center justify-center gap-2 w-full px-3 py-2.5 rounded-xl
                  bg-red-50 hover:bg-red-100 text-primary border border-red-200
                  text-sm font-semibold no-underline transition-colors">
            <span class="material-symbols-outlined text-[16px]">logout</span>
            Sign Out
        </button>
        </form>
    </div>

</aside>
