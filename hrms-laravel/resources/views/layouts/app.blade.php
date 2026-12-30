{{-- Staff page shell, as in the Java JSPs (dashboard.jsp) --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>{{ $pageTitle ?? 'Dashboard' }} &mdash; Glosev HRMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" />
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script src="{{ asset('assets/js/tailwind-config.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}" />
    {{-- Phone layout only (everything in it is inside a max-width: 767px media query) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
    <script src="{{ asset('assets/js/mobile-tables.js') }}" defer></script>
    @include('partials.session-guard')
    @stack('head')
</head>
<body class="bg-surface-container-low text-on-surface font-body-lg antialiased">
    @include('partials.sidebar')
    <div class="glosev-main">
        @include('partials.navbar')
        <main{!! $__env->hasSection('mainId') ? ' id="'.e($__env->yieldContent('mainId')).'"' : '' !!} class="@yield('mainClass', 'flex-1 px-lg py-lg md:px-[32px] md:py-[32px] page-enter')">
            @yield('content')
        </main>
        @yield('afterMain')
    </div>
    @stack('scripts')
</body>
</html>
