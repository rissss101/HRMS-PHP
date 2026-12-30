{{-- Admin page shell, as in admin/dashboard.jsp. Tidied on request (2026-12-22): one sidebar, a slim top bar and shared component styles. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>{{ $pageTitle ?? (app(\App\Services\AdminContext::class)->current()?->isSuperadmin() ? 'Superadmin Master Console' : 'HR Admin Dashboard') }} &mdash; Glosev HRMS</title>
    <meta name="robots" content="noindex, nofollow" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" />
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script src="{{ asset('assets/js/tailwind-config.js') }}"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .icon-filled { font-variation-settings: 'FILL' 1, 'wght' 400; }

        /* Sidebar width token */
        .w-sidebar { width: 256px; min-width: 256px; }

        /* Subtle scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 99px; }
        ::-webkit-scrollbar-thumb:hover { background: #9ca3af; }

        /* Toast slide-in */
        @@keyframes toastIn { from { opacity:0; transform:translateY(-8px); } to { opacity:1; transform:translateY(0); } }
        .toast-animate { animation: toastIn 0.25s cubic-bezier(0.22,1,0.36,1) both; }

        /* Kept for the pages that still use them (approvals, manage leave, upload payslips) */
        .stat-card { transition: box-shadow 0.2s; }
        .stat-card:hover { box-shadow: 0 4px 16px rgba(15,23,42,0.06); }
        .emp-row { transition: background 0.1s; }
        .nav-active { border-left: 3px solid #b7131a; }
        .nav-inactive { border-left: 3px solid transparent; }
        @@keyframes pulseDot { 0%,100%{opacity:1;} 50%{opacity:0.35;} }
        .pulse-dot { animation: pulseDot 2s ease-in-out infinite; }
        .nav-badge { font-size: 11px; font-weight: 600; min-width: 20px; line-height: 1; text-align: center; }
    </style>
    {{-- Shared building blocks for admin pages: buttons, badges, cards, tables. --}}
    <style type="text/tailwindcss">
        @@layer components {
            .adm-card { @apply bg-white border border-gray-200 rounded-xl shadow-sm; }
            .adm-card-header { @apply flex flex-wrap items-center gap-3 px-5 py-4 border-b border-gray-100; }
            .adm-card-title { @apply text-sm font-bold text-gray-900 uppercase tracking-wide; }
            .adm-label { @apply flex items-center gap-1 text-[11px] font-bold text-gray-500 uppercase tracking-wider; }
            .adm-kpi { @apply block w-full text-left bg-white border border-gray-200 rounded-xl shadow-sm p-4 transition-all duration-200 cursor-pointer no-underline hover:border-red-300 hover:shadow-md; }
            .adm-kpi-on { @apply border-primary bg-red-50 ring-1 ring-primary shadow-sm; }
            .adm-kpi-on .kpi-label, .adm-kpi-on .kpi-icon { @apply text-primary; }
            .adm-btn { @apply inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition-colors cursor-pointer no-underline whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30; }
            .adm-btn-sm { @apply px-2.5 py-1.5 text-[11px]; }
            .adm-btn-primary { @apply bg-primary text-white hover:bg-red-800 shadow-sm; }
            .adm-btn-secondary { @apply bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 shadow-sm; }
            .adm-btn-success { @apply bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm; }
            .adm-btn-danger { @apply bg-white text-primary border border-primary/40 hover:bg-red-50; }
            .adm-btn-ghost { @apply text-gray-600 hover:bg-gray-100 hover:text-gray-900; }
            .adm-badge { @apply inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wide ring-1 ring-inset whitespace-nowrap; }
            .adm-badge-green { @apply bg-emerald-50 text-emerald-700 ring-emerald-600/20; }
            .adm-badge-red { @apply bg-red-50 text-primary ring-primary/20; }
            .adm-badge-amber { @apply bg-amber-50 text-amber-800 ring-amber-600/20; }
            .adm-badge-blue { @apply bg-sky-50 text-sky-700 ring-sky-600/20; }
            .adm-badge-gray { @apply bg-gray-100 text-gray-700 ring-gray-500/20; }
            .adm-input { @apply block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 placeholder-gray-400 shadow-sm focus:border-primary focus:ring-1 focus:ring-primary outline-none; }
            .adm-th { @apply px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider whitespace-nowrap; }
            .adm-td { @apply px-5 py-3.5 text-xs text-gray-700 align-middle; }
            .adm-avatar { @apply w-9 h-9 rounded-full bg-red-50 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0; }
        }
    </style>
    {{-- Phone layout only (everything in it is inside a max-width: 767px media query) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
    <script src="{{ asset('assets/js/mobile-tables.js') }}" defer></script>
    @include('partials.session-guard')
    @stack('head')
</head>
<body class="bg-gray-50 text-gray-900 flex h-screen overflow-hidden antialiased">
    @include('partials.admin.sidebar')
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        @include('partials.admin.navbar')
        @include('partials.admin.email-reminder')
        <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
            @yield('content')
        </main>
    </div>
    @stack('scripts')
</body>
</html>
