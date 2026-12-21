{{-- Admin page shell, as in admin/dashboard.jsp --}}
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
        .w-sidebar { width: 260px; min-width: 260px; }

        /* Subtle scrollbar */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 99px; }
        ::-webkit-scrollbar-thumb:hover { background: #9ca3af; }

        /* Toast slide-in */
        @@keyframes toastIn { from { opacity:0; transform:translateX(20px); } to { opacity:1; transform:translateX(0); } }
        .toast-animate { animation: toastIn 0.3s cubic-bezier(0.22,1,0.36,1) both; }

        /* Stat card hover lift */
        .stat-card { transition: box-shadow 0.2s, transform 0.2s; }
        .stat-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,0.08); transform: translateY(-2px); }

        /* Table row hover */
        .emp-row { transition: background 0.1s; }

        /* Nav active left border */
        .nav-active { border-left: 3px solid #b7131a; }
        .nav-inactive { border-left: 3px solid transparent; }

        /* Pulse dot */
        @@keyframes pulseDot { 0%,100%{opacity:1;} 50%{opacity:0.35;} }
        .pulse-dot { animation: pulseDot 2s ease-in-out infinite; }

        /* Badge pill */
        .nav-badge { font-size: 10px; font-weight: 700; min-width: 18px; line-height: 1; }
    </style>
    @stack('head')
</head>
<body class="bg-slate-50 text-gray-900 flex h-screen overflow-hidden">
    @include('partials.admin.sidebar')
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        @include('partials.admin.navbar')
        <div class="flex-1 overflow-y-auto p-6">
            @yield('content')
        </div>
    </div>
    @stack('scripts')
</body>
</html>
