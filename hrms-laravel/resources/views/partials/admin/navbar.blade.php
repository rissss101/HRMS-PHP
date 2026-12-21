{{-- Replaces: hrms-java/HRMS/web/admin/components/navbar.jsp --}}
@php
    $sa = app(\App\Services\AdminContext::class)->current();
    $saName = $sa?->username ?? 'Admin';
    if (empty($pageTitle) || $pageTitle === 'Admin Dashboard') {
        $pageTitle = $sa?->isSuperadmin() ? 'Superadmin Master Console' : 'HR Admin Dashboard';
    }
@endphp
<style>
    @keyframes pulseDot { 0%,100%{opacity:1;} 50%{opacity:0.35;} }
    .pulse-dot { animation: pulseDot 2s ease-in-out infinite; }
</style>

<!-- ═══════════════════════════════════════════════════════════════════════════
     ADMIN TOP NAVIGATION BAR
═══════════════════════════════════════════════════════════════════════════ -->
<header class="h-16 bg-white border-b border-gray-200 flex items-center px-4 md:px-6 gap-3 md:gap-4 shrink-0">
    <button id="sidebarToggle" type="button" class="md:hidden p-1.5 -ml-1 rounded-lg text-gray-600 hover:text-gray-900 hover:bg-gray-100 transition-colors focus:outline-none"
            aria-label="Open navigation" aria-expanded="false" onclick="toggleSidebar()">
        <span class="material-symbols-outlined">menu</span>
    </button>
    <div class="flex-1 min-w-0">
        <h1 class="text-base font-bold text-gray-900 leading-tight truncate">{{ $pageTitle }}</h1>
        <p class="text-xs text-gray-400 mt-0.5" id="topbarTime"></p>
    </div>

    <!-- System status pill -->
    <div class="hidden sm:flex items-center gap-2 px-3 py-1.5 bg-emerald-50 border border-emerald-200 rounded-full text-xs font-semibold text-emerald-700">
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 pulse-dot flex-shrink-0"></span>
        System Online
    </div>

    <!-- Admin chip -->
    <div class="hidden md:flex items-center gap-2 px-3 py-1.5 bg-gray-100 border border-gray-200 rounded-full text-xs font-semibold text-gray-700">
        <span class="material-symbols-outlined icon-filled text-primary text-[14px]">admin_panel_settings</span>
        {{ $saName }}
    </div>
</header>

<script src="{{ asset('assets/js/mobile-nav.js') }}"></script>
<script>
    (function() {
        function updateAdminClock() {
            const el = document.getElementById('topbarTime');
            if (!el) return;
            el.textContent = new Date().toLocaleString('en-MY', {
                weekday: 'short', year: 'numeric', month: 'short',
                day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit'
            });
        }
        updateAdminClock();
        if (!window._adminClockInterval) {
            window._adminClockInterval = setInterval(updateAdminClock, 1000);
        }
    })();
</script>
