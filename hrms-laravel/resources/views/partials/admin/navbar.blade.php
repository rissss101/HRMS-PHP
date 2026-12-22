{{-- Replaces: hrms-java/HRMS/web/admin/components/navbar.jsp. Tidied on request (2026-12-22): breadcrumb and date; the page itself carries its title. --}}
@php
    $sa = app(\App\Services\AdminContext::class)->current();
    $saName = $sa?->username ?? 'Admin';
    $portal = $sa?->isSuperadmin() ? 'Superadmin Console' : 'HR Admin Portal';
    if (empty($pageTitle) || $pageTitle === 'Admin Dashboard') {
        $pageTitle = 'Dashboard';
    }
@endphp

<header class="h-16 bg-white border-b border-gray-200 flex items-center px-4 sm:px-6 lg:px-8 gap-3 shrink-0">
    <button id="sidebarToggle" type="button" class="md:hidden p-1.5 -ml-1 rounded-lg text-gray-600 hover:text-gray-900 hover:bg-gray-100 transition-colors focus:outline-none"
            aria-label="Open navigation" aria-expanded="false" onclick="toggleSidebar()">
        <span class="material-symbols-outlined">menu</span>
    </button>

    <nav aria-label="Breadcrumb" class="flex-1 min-w-0">
        <ol class="flex items-center gap-1.5 text-sm min-w-0">
            <li class="hidden sm:block">
                <a href="{{ route('admin.dashboard') }}" class="text-gray-500 hover:text-gray-700 no-underline">{{ $portal }}</a>
            </li>
            <li class="hidden sm:block text-gray-300" aria-hidden="true">
                <span class="material-symbols-outlined text-[18px] align-middle">chevron_right</span>
            </li>
            <li class="font-semibold text-gray-900 truncate" aria-current="page">{{ $pageTitle }}</li>
        </ol>
    </nav>

    <span class="hidden lg:inline text-sm text-gray-500">{{ now()->format('l, j F Y') }}</span>

    <div class="hidden md:flex items-center gap-2 pl-3 ml-1 border-l border-gray-200">
        <span class="material-symbols-outlined icon-filled text-primary text-[18px]">admin_panel_settings</span>
        <span class="text-sm font-medium text-gray-700">{{ $saName }}</span>
    </div>
</header>

<script src="{{ asset('assets/js/mobile-nav.js') }}"></script>
