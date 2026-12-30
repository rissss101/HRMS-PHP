{{-- Replaces: hrms-java/HRMS/web/tv_calendar.jsp (calendar.jsp and global_calendar.jsp included it) --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Auto-Refresh every 1 minute (60 seconds) for digital signage TV -->
    <meta http-equiv="refresh" content="60">
    <title>Glosev HRMS — Office Movement &amp; Availability Board</title>

    <!-- Google Fonts: Inter (Standard HRMS typography) & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=JetBrains+Mono:wght@500;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" rel="stylesheet">

    <!-- Tailwind CSS (CDN) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                        mono: ['JetBrains Mono', 'Roboto Mono', 'monospace']
                    },
                    colors: {
                        brand: {
                            50: '#fef2f2',
                            100: '#fee2e2',
                            500: '#ef4444',
                            600: '#dc2626',
                            700: '#b91c1c',
                            800: '#991b1b',
                            900: '#7f1d1d'
                        }
                    }
                }
            }
        }
    </script>

    <!-- FullCalendar 6.1.15 (Global Bundle) -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>

    <style>
        /* Light Theme Styling for FullCalendar matching HRMS standard & High TV Contrast */
        .fc {
            --fc-border-color: #e5e7eb; /* border-gray-200: subtle inner cell dividers */
            --fc-daygrid-event-dot-width: 10px;
            --fc-neutral-bg-color: #f9fafb;
            --fc-page-bg-color: transparent;
            --fc-today-bg-color: #fef2f2 !important; /* Light red (red-50) replacing FullCalendar default yellow */
            font-family: inherit;
            width: 100% !important;
        }

        /* Day Cell Clickable Trigger */
        .fc-daygrid-day {
            cursor: pointer !important;
            transition: background-color 0.15s ease-in-out;
        }
        .fc-daygrid-day:hover {
            background-color: #f9fafb !important;
        }

        /* Task 1: Allow calendar view harness and scrollgrid to expand for all month rows without cropping */
        .fc,
        .fc .fc-view-harness,
        .fc .fc-daygrid,
        .fc .fc-scrollgrid,
        .fc .fc-scroller,
        .fc .fc-scroller-liquid-absolute {
            overflow: visible !important;
            height: auto !important;
            max-height: none !important;
        }

        .fc .fc-toolbar.fc-header-toolbar {
            margin-bottom: 0.35rem;
            padding: 0 0.4rem;
        }

        /* Task 1: Month/Year header stepped down ~20% to text-2xl/text-3xl */
        .fc .fc-toolbar-title {
            font-size: 1.35rem !important; /* stepped down ~20% from 2rem */
            font-weight: 800 !important;
            letter-spacing: -0.025em;
            color: #111827 !important;
        }

        .fc .fc-button-primary {
            background-color: #ffffff !important;
            border-color: #d1d5db !important;
            color: #1f2937 !important;
            font-size: 0.78rem !important;
            font-weight: 700;
            padding: 0.25rem 0.6rem;
            border-radius: 0.375rem;
            text-transform: capitalize;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            transition: all 0.2s;
        }

        .fc .fc-button-primary:hover {
            background-color: #f3f4f6 !important;
            border-color: #9ca3af !important;
            color: #111827 !important;
        }

        .fc .fc-button-primary:disabled {
            background-color: #f9fafb !important;
            border-color: #e5e7eb !important;
            color: #9ca3af !important;
            opacity: 0.6;
        }

        .fc .fc-button-primary:not(:disabled).fc-button-active,
        .fc .fc-button-primary:not(:disabled):active {
            background-color: #b91c1c !important; /* red-700 */
            border-color: #991b1b !important;
            color: #ffffff !important;
            box-shadow: 0 2px 4px rgba(185, 28, 28, 0.3);
        }

        /* Day headers with subtle border-gray-200 */
        .fc-theme-standard th {
            background-color: #f3f4f6;
            border-color: #e5e7eb !important; /* border-gray-200 */
            color: #1f2937;
            font-weight: 800;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.05em;
            padding: 0.3rem 0;
        }

        /* ─── Task 1: Equalize Grid Cell Dimensions (Uniform Height & Width) ─── */
        /* Table-fixed on all calendar grid tables to prevent any cell stretching unevenly */
        .fc .fc-scrollgrid,
        .fc .fc-scrollgrid-sync-table,
        .fc .fc-col-header,
        .fc .fc-daygrid-body,
        .fc .fc-daygrid-body table,
        .fc .fc-scrollgrid-section-body table {
            table-layout: fixed !important;
            width: 100% !important;
        }

        /* Strictly equal 1/7th width (14.2857%) for all 7 day columns (Sun through Sat) */
        .fc .fc-col-header-cell,
        .fc .fc-daygrid-day {
            width: 14.2857% !important;
            max-width: 14.2857% !important;
            min-width: 14.2857% !important;
            box-sizing: border-box !important;
            border-color: #e5e7eb !important; /* border-gray-200 */
            background-color: #ffffff;
            vertical-align: top !important;
            position: relative;
        }

        /* ─── Task 1 & 2: Fixed 6-Row (42-Cell) Uniform Day Cell Dimensions for Month View ─── */
        .fc-dayGridMonth-view .fc-daygrid-day-frame,
        .fc .fc-dayGridMonth-view .fc-daygrid-day-frame {
            min-height: 93px !important;
            max-height: none !important;
            height: auto !important;
            overflow: visible !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: flex-start !important;
            align-items: stretch !important;
            padding: 3px 4px 1.25rem 4px !important; /* pb-5 (bottom padding explicitly reserved for badge) */
            position: relative !important;
            box-sizing: border-box !important;
        }

        /* Allow calendar view harness to display all 6 month rows without cropping */
        .fc .fc-view-harness {
            overflow: visible !important;
            height: auto !important;
            max-height: none !important;
        }

        .fc-dayGridMonth-view .fc-daygrid-day,
        .fc .fc-dayGridMonth-view .fc-daygrid-day {
            min-height: 93px !important;
            max-height: none !important;
            height: auto !important;
            overflow: visible !important;
            vertical-align: top !important;
            position: relative !important;
        }

        /* Week View: Single 7-day row naturally expands to fill available height */
        .fc-dayGridWeek-view .fc-daygrid-day-frame,
        .fc .fc-dayGridWeek-view .fc-daygrid-day-frame {
            min-height: 460px !important;
            height: 100% !important;
            max-height: none !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: flex-start !important;
            align-items: stretch !important;
            padding: 6px !important;
            overflow-y: auto !important;
            box-sizing: border-box !important;
        }

        .fc-dayGridWeek-view .fc-daygrid-day,
        .fc .fc-dayGridWeek-view .fc-daygrid-day {
            min-height: 460px !important;
            height: 100% !important;
            max-height: none !important;
            vertical-align: top !important;
        }

        /* Dedicated date number isolated at top right */
        .fc .fc-daygrid-day-top {
            display: flex !important;
            flex-direction: row !important;
            justify-content: flex-end !important;
            align-items: center !important;
            width: 100% !important;
            text-align: right !important;
            margin: 0 !important;
            margin-bottom: 0 !important;
            padding: 0 2px !important;
            height: 16px !important;
            min-height: 16px !important;
            max-height: 16px !important;
            flex-shrink: 0 !important;
            position: relative !important;
            z-index: 20 !important;
        }

        .fc .fc-daygrid-day-number {
            font-size: 0.72rem !important;
            font-weight: 700 !important;
            color: #4b5563 !important; /* text-gray-600 */
            padding: 0 0.15rem !important;
            line-height: 16px !important;
            text-align: right !important;
            display: inline-block !important;
            text-decoration: none !important;
        }

        /* Today Date Cell */
        /* 1. Apply the red background directly to the table cell base layer */
        td.fc-day-today,
        .fc .fc-day-today,
        .fc-theme-standard td.fc-day-today,
        .fc .fc-daygrid-day.fc-day-today {
            background-color: #fff1f2 !important; 
            z-index: 1 !important;
        }

        .fc .fc-day-today .fc-daygrid-day-number {
            color: #b91c1c !important; /* red-700 */
            font-weight: 800 !important;
        }

        /* 2. Push FullCalendar's internal background harness to the back */
        .fc-day-today .fc-daygrid-day-bg,
        .fc .fc-day-today .fc-daygrid-day-bg {
            z-index: 1 !important; 
        }

        /* 3. Ensure the frame allows layers to stack properly */
        .fc-day-today .fc-daygrid-day-frame,
        .fc .fc-day-today .fc-daygrid-day-frame {
            position: relative !important;
            z-index: 2 !important;
            background-color: transparent !important; /* Prevent the frame from masking */
        }

        /* 4. Pull the event container to the absolute front */
        .fc-day-today .fc-daygrid-day-events,
        .fc .fc-day-today .fc-daygrid-day-events {
            position: relative !important;
            z-index: 9999 !important; 
            pointer-events: auto !important;
            opacity: 1 !important;
            visibility: visible !important;
        }

        .fc-day-today .fc-daygrid-event-harness,
        .fc .fc-day-today .fc-daygrid-event-harness {
            position: relative !important;
            z-index: 9999 !important;
            visibility: visible !important;
            opacity: 1 !important;
        }

        /* Force the events container to stay visible and on top */
        .fc .fc-daygrid-day-frame {
            position: relative !important;
            z-index: 1 !important;
        }

        /* 1. The Parent Cell: Must be relative, align-top (if table), and fixed height */
        .fc .fc-daygrid-day {
            position: relative !important;
            vertical-align: top !important;
            height: 96px !important; /* h-24 */
            min-height: 96px !important;
        }

        .fc .fc-daygrid-day-frame {
            position: relative !important;
            height: 96px !important;
            min-height: 96px !important;
            box-sizing: border-box !important;
            padding: 4px !important; /* p-1 */
            display: flex !important;
            flex-direction: column !important;
            justify-content: flex-start !important;
            align-items: stretch !important;
        }

        /* Date Number */
        .fc .fc-daygrid-day-top {
            display: flex !important;
            justify-content: flex-end !important;
            align-items: center !important;
            font-size: 0.875rem !important; /* text-sm */
            color: #6b7280 !important; /* text-gray-500 */
            font-weight: 500 !important; /* font-medium */
            margin-bottom: 4px !important; /* mb-1 */
            line-height: 1 !important;
        }

        /* 2. The Tags Container: Fixed max-height, hide any overflow (Task 1 & Task 2) */
        .fc .fc-daygrid-day-events,
        .leave-tags-container {
            margin: 0 !important;
            padding: 0 4px !important; /* px-1 */
            gap: 4px !important; /* gap-1 */
            height: 46px !important; /* h-[46px] */
            max-height: 46px !important;
            overflow: hidden !important;
            overflow-x: hidden !important;
            overflow-y: hidden !important;
            scrollbar-width: none !important;
            -ms-overflow-style: none !important;
            display: flex !important;
            flex-direction: column !important;
            width: 100% !important;
            position: static !important; /* Not relative, preventing stray elements from anchoring inside it */
            z-index: 1 !important;
            flex-shrink: 0 !important;
        }

        /* Suppress custom Webkit scrollbars completely on tags container */
        .fc .fc-daygrid-day-events::-webkit-scrollbar,
        .leave-tags-container::-webkit-scrollbar {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        /* 3. The Tag: flex-shrink-0 prevents crushing, h-5 forces exact height */
        .fc .fc-daygrid-event-harness {
            width: 100% !important;
            height: 20px !important; /* h-5 */
            min-height: 20px !important;
            max-height: 20px !important;
            flex-shrink: 0 !important;
            margin: 0 !important;
            top: auto !important;
            position: relative !important;
        }

        /* Force index 0 and 1 event harnesses to ALWAYS remain visible and never collapse/hide */
        .fc .fc-daygrid-day-events .fc-daygrid-event-harness:nth-child(1),
        .fc .fc-daygrid-day-events .fc-daygrid-event-harness:nth-child(2) {
            display: block !important;
            visibility: visible !important;
            height: 20px !important;
            min-height: 20px !important;
            max-height: 20px !important;
            flex-shrink: 0 !important;
            opacity: 1 !important;
        }

        /* Hide 3rd and subsequent event harnesses (they are represented by +X more badge) */
        .fc .fc-daygrid-day-events .fc-daygrid-event-harness:nth-child(n+3),
        .fc .fc-daygrid-day-events .fc-daygrid-event-harness:nth-child(n+3).fc-daygrid-event-harness-hidden {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: hidden !important;
        }

        /* Purge any stray element/badge floating inside the tag container (Task 1) */
        .fc .fc-daygrid-day-events .fc-daygrid-day-bottom,
        .fc .fc-daygrid-day-events .fc-daygrid-more-link {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            width: 0 !important;
            padding: 0 !important;
            margin: 0 !important;
            border: none !important;
        }

        /* 4. The Real Badge: Sitting at the bottom right of the parent cell (Task 3) */
        .fc .fc-daygrid-day-frame > .leave-overflow-badge,
        .leave-overflow-badge {
            position: absolute !important;
            bottom: 0.25rem !important; /* bottom-1 */
            right: 0.25rem !important;  /* right-1 */
            font-size: 10px !important; /* text-[10px] */
            font-weight: 700 !important; /* font-bold */
            color: #6b7280 !important; /* text-gray-500 */
            background-color: #f3f4f6 !important; /* bg-gray-100 */
            border: 1px solid #e5e7eb !important; /* border border-gray-200 */
            border-radius: 0.25rem !important; /* rounded */
            padding: 0.125rem 0.375rem !important; /* px-1.5 py-0.5 */
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05) !important; /* shadow-sm */
            z-index: 10 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            text-decoration: none !important;
            line-height: 1 !important;
            cursor: pointer !important;
            transition: background-color 0.15s ease-in-out, color 0.15s ease-in-out, border-color 0.15s ease-in-out !important;
            white-space: nowrap !important;
        }

        .fc .fc-daygrid-more-link:hover,
        .leave-overflow-badge:hover {
            background-color: #e5e7eb !important; /* hover:bg-gray-200 */
            color: #374151 !important;
            border-color: #d1d5db !important;
        }

        /* Popover styling when +X more is clicked */
        .fc .fc-popover {
            background-color: #ffffff !important;
            border: 1px solid #d1d5db !important;
            border-radius: 0.75rem !important;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15), 0 10px 10px -5px rgba(0, 0, 0, 0.04) !important;
            z-index: 9999 !important;
            overflow: hidden !important;
            min-width: 260px !important;
            max-width: 320px !important;
        }

        .fc .fc-popover-header {
            background-color: #f9fafb !important;
            padding: 8px 12px !important;
            border-bottom: 1px solid #e5e7eb !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            font-weight: 700 !important;
            font-size: 0.825rem !important;
            color: #111827 !important;
        }

        .fc .fc-popover-close {
            cursor: pointer !important;
            opacity: 0.6 !important;
            font-size: 1.1rem !important;
            line-height: 1 !important;
            color: #4b5563 !important;
        }

        .fc .fc-popover-close:hover {
            opacity: 1 !important;
            color: #111827 !important;
        }

        .fc .fc-popover-body {
            padding: 8px !important;
            max-height: 280px !important;
            overflow-y: auto !important;
            display: flex !important;
            flex-direction: column !important;
            gap: 4px !important;
        }

        .fc-popover-body .fc-daygrid-event-harness {
            position: relative !important;
            visibility: visible !important;
            display: block !important;
            margin-bottom: 4px !important;
        }

        /* ─── Task 2: Reset Single-Line Ellipsis on Event Container ─── */
        .fc-event {
            position: relative !important;
            top: auto !important;
            left: auto !important;
            right: auto !important;
            display: block !important;
            width: 100% !important;
            box-sizing: border-box !important;
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            margin: 0 !important;
            cursor: pointer;
            text-decoration: none !important;
            overflow: visible !important;
            white-space: normal !important;
        }

        .fc-event:focus, .fc-event:hover {
            outline: none !important;
        }

        .fc-event-main {
            width: 100% !important;
            padding: 0 !important;
            overflow: visible !important;
            white-space: normal !important;
            color: inherit !important;
        }

        /* Horizontal Date Ribbon scrollbar hiding */
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        /* Clean scrollbars */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track {
            background: #f3f4f6;
        }
        ::-webkit-scrollbar-thumb {
            background: #d1d5db;
            border-radius: 9999px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #9ca3af;
        }
    </style>
    {{-- Phone layout only (everything in it is inside a max-width: 767px media query) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
</head>
<body class="min-h-screen lg:h-screen w-full lg:w-screen overflow-x-hidden overflow-y-auto lg:overflow-hidden flex flex-col bg-gray-50 text-gray-900 font-sans antialiased select-none">

    <!-- ─────────────────────────────────────────────────────────────
         TOP BAR:
         - Task 1: Enlarge Glosev Logo inside Secret Login Button (Top Left)
         - Task 2: Protect Header with flex-shrink-0 shrink-0
         - Live Clock Widget Preserved with Brand Border (Top Right)
         ───────────────────────────────────────────────────────────── -->
    <!-- ─────────────────────────────────────────────────────────────
         TOP BAR:
         - Standardized Header & Navbar: bg-white border-b border-gray-200 shadow-sm
         - Clock Box: bg-white border border-gray-200 rounded-xl shadow-sm
         - Preserved Logo sizing
         ───────────────────────────────────────────────────────────── -->
    <header class="w-full bg-white border-b border-gray-200 px-4 md:px-5 py-2 md:py-2.5 flex flex-col md:flex-row items-center justify-between gap-3 flex-shrink-0 shrink-0 shadow-sm z-20 relative">
        
        <!-- Glosev Logo inside secret login trigger -->
        <div class="flex items-center justify-start w-full">
    <!-- Added -ml-6 to pull the scaled bounding box to the left -->
            <a href="{{ route('login') }}" 
            class="cursor-pointer transition-transform hover:scale-105 inline-block -ml-6"
            title="Glosev HRMS Staff Login">
                <img src="{{ asset('assets/img/Glosev-logo.png') }}" 
                    onerror="this.onerror=null; this.src='{{ asset('assets/img/Glosev-logo.jpg') }}';"
                    alt="Glosev Logo" 
                    class="h-14 w-auto object-contain transform scale-[2.5] origin-left drop-shadow-md">
            </a>
        </div>

        <!-- Live Clock Widget (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
        <div class="flex items-center gap-4 bg-white px-4 md:px-5 py-1.5 md:py-2 rounded-xl border border-gray-200 shadow-sm shrink-0">
            <div class="text-right">
                <div id="liveDay" class="text-xs md:text-sm font-black uppercase tracking-wider text-red-700">
                    WEDNESDAY
                </div>
                <div id="liveDate" class="text-[11px] md:text-xs font-bold text-gray-700 tracking-normal">
                    07 OCTOBER 2026
                </div>
            </div>
            <div class="h-9 w-[1px] bg-gray-200"></div>
            <div class="text-left font-mono">
                <div id="liveTime" class="text-2xl md:text-4xl font-black tracking-normal text-gray-900">
                    12:00:00 PM
                </div>
            </div>
        </div>
    </header>

    <!-- ─────────────────────────────────────────────────────────────
         MAIN DISPLAY: CALENDAR GRID & TODAY'S MOVEMENT BOARD
         ───────────────────────────────────────────────────────────── -->
    <main class="flex-1 w-full max-w-[1920px] mx-auto p-2.5 md:p-3 pb-24 lg:pb-3 flex flex-col lg:min-h-0 lg:overflow-hidden">
        <div class="h-auto lg:h-full grid grid-cols-1 lg:grid-cols-12 gap-3 lg:overflow-hidden">

            <!-- MAIN LEFT WRAPPER: Calendar Section (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
            <section class="lg:col-span-9 bg-white border border-gray-200 rounded-xl p-3 md:p-4 flex flex-col h-auto lg:h-full lg:min-h-0 shadow-sm relative overflow-visible lg:overflow-hidden">
                <div class="flex items-center justify-between mb-2 border-b border-gray-200 pb-2 shrink-0">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-red-700 text-[22px]">calendar_month</span>
                        <h2 class="text-lg md:text-xl font-bold text-gray-900 tracking-tight">Staff Availability Schedule</h2>
                    </div>
                    <!-- Legend Badges -->
                    <div class="hidden sm:flex items-center gap-2 text-[11px] md:text-xs font-bold">
                        <span class="inline-flex items-center gap-1.5 text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-300">
                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span> Annual (AL)
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-rose-800 bg-rose-50 px-2 py-0.5 rounded-md border border-rose-300">
                            <span class="w-2 h-2 rounded-full bg-rose-600"></span> Medical (MC)
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-amber-900 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-300">
                            <span class="w-2 h-2 rounded-full bg-amber-600"></span> Emergency (EL)
                        </span>
                        <!-- <span class="inline-flex items-center gap-1.5 text-sky-900 bg-sky-50 px-2 py-0.5 rounded-md border border-sky-300">
                            <span class="w-2 h-2 rounded-full bg-sky-600"></span> Outstation
                        </span> -->
                        <span class="inline-flex items-center gap-1.5 text-indigo-900 bg-indigo-50 px-2 py-0.5 rounded-md border border-indigo-300">
                            <span class="w-2 h-2 rounded-full bg-indigo-600"></span> Activity
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-red-900 bg-red-50 px-2 py-0.5 rounded-md border border-red-300">
                            <span class="w-2 h-2 rounded-full bg-red-600"></span> Holiday
                        </span>
                    </div>
                </div>

                <!-- TASK 1: DESKTOP-ONLY CALENDAR CONTAINER -->
                <div id="desktop-calendar-wrapper" class="hidden md:flex flex-col flex-1 min-h-0 w-full px-2 md:px-6 overflow-hidden">
                    <div id="calendar" class="w-full flex-1 min-h-0 overflow-y-auto overflow-x-hidden"></div>
                </div>

                <!-- TASK 1 & 2: MOBILE-ONLY BESPOKE COMPONENT (APP-LIKE UI) -->
                <div id="mobile-calendar-wrapper" class="flex md:hidden w-full h-auto flex-col gap-3">
                    <!-- Mobile Header: Date / Month & Navigation -->
                    <div class="flex items-center justify-between bg-gray-50 border border-gray-200 rounded-xl px-2.5 py-1.5 shrink-0 shadow-2xs">
                        <button type="button" onclick="navigateMobileDays(-7)" class="p-1 rounded-lg hover:bg-gray-200 text-gray-700 transition-colors" title="Previous 7 Days">
                            <span class="material-symbols-outlined text-[20px] leading-none">chevron_left</span>
                        </button>
                        <div class="text-center flex-1 min-w-0 px-2 cursor-pointer" onclick="goToMobileToday()">
                            <div id="mobile-selected-month" class="text-[10px] font-black uppercase tracking-wider text-red-700 font-mono leading-tight">OCTOBER 2026</div>
                            <div id="mobile-selected-date-str" class="text-xs sm:text-sm font-extrabold text-gray-900 truncate leading-tight">Today</div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="goToMobileToday()" class="text-[10px] font-extrabold px-2 py-0.5 rounded-lg bg-white border border-gray-300 text-gray-700 hover:bg-gray-100 shadow-2xs">Today</button>
                            <button type="button" onclick="navigateMobileDays(7)" class="p-1 rounded-lg hover:bg-gray-200 text-gray-700 transition-colors" title="Next 7 Days">
                                <span class="material-symbols-outlined text-[20px] leading-none">chevron_right</span>
                            </button>
                        </div>
                    </div>

                    <!-- Horizontal Date Ribbon: 14 snap-scrolling day cards -->
                    <div id="mobile-date-ribbon" class="overflow-x-auto flex gap-2 snap-x py-1.5 px-0.5 shrink-0 no-scrollbar select-none">
                        <!-- Populated dynamically by renderMobileRibbon() -->
                    </div>

                    <!-- Feed Header -->
                    <div class="flex items-center justify-between px-1 shrink-0">
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-500">Day Schedule</span>
                        <span id="mobile-feed-count" class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-gray-100 text-gray-700 font-mono">0 records</span>
                    </div>

                    <!-- Daily Event Feed -->
                    <div id="mobile-event-feed" class="h-auto flex flex-col gap-3">
                        <!-- Populated dynamically by selectMobileDate() -->
                    </div>

                    <!-- Empty State -->
                    <div id="mobile-feed-empty" class="hidden flex-col items-center justify-center py-8 px-4 text-center">
                        <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mb-2 border border-emerald-200">
                            <span class="material-symbols-outlined text-2xl">event_available</span>
                        </div>
                        <h4 class="text-sm font-bold text-gray-900 mb-0.5">No staff on leave or activities today.</h4>
                        <p class="text-xs text-gray-500">All team members are active and present on duty.</p>
                    </div>
                </div>
            </section>

            <!-- RIGHT SIDEBAR: TODAY'S MOVEMENTS & METRICS (Col 3) -->
            <aside class="lg:col-span-3 flex flex-col gap-2.5 h-auto lg:h-full lg:min-h-0 lg:overflow-hidden">

                <!-- Today's Absentee & Outstation Summary Header -->
                <div class="grid grid-cols-2 gap-2.5 shrink-0">
                    <!-- "On Leave Today" summary card (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
                    <div class="bg-white border border-gray-200 p-2.5 md:p-3 rounded-xl shadow-sm relative overflow-hidden">
                        <div class="absolute -right-2 -bottom-2 opacity-10">
                            <span class="material-symbols-outlined text-[50px] text-red-700">event_busy</span>
                        </div>
                        <span class="text-[11px] md:text-xs font-extrabold uppercase tracking-wider text-gray-700 block mb-0.5">On Leave Today</span>
                        <span class="text-3xl md:text-4xl font-black text-red-700 font-mono tracking-tight">{{ count($todayLeaves) }}</span>
                        <span class="text-[10px] md:text-[11px] font-bold text-gray-700 block mt-0.5">Approved Absences</span>
                    </div>

                    <!-- "Activity Today" summary card (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
                    <div class="bg-white border border-gray-200 p-2.5 md:p-3 rounded-xl shadow-sm relative overflow-hidden">
                        <div class="absolute -right-2 -bottom-2 opacity-10">
                            <span class="material-symbols-outlined text-[50px] text-red-700">commute</span>
                        </div>
                        <span class="text-[11px] md:text-xs font-extrabold uppercase tracking-wider text-gray-700 block mb-0.5">Activity Today</span>
                        <span class="text-3xl md:text-4xl font-black text-red-700 font-mono tracking-tight">{{ count($todayActivities) }}</span>
                        <span class="text-[10px] md:text-[11px] font-bold text-gray-700 block mt-0.5">Tasks, Visits &amp; Meetings</span>
                    </div>
                </div>

                <!-- Card 1: "Staff on Leave Today" list wrapper (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
                <div class="bg-white border border-gray-200 rounded-xl p-3 shadow-sm flex flex-col h-auto lg:h-full lg:flex-1 lg:min-h-0 lg:overflow-hidden">
                    <div class="flex items-center justify-between pb-2 border-b border-gray-200 mb-1.5 shrink-0">
                        <div class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-red-700 text-[19px]">person_off</span>
                            <h3 class="text-xs md:text-sm font-bold uppercase tracking-wider text-gray-900">Staff On Leave Today</h3>
                        </div>
                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-red-100 text-red-800 border border-red-300 font-mono">{{ count($todayLeaves) }}</span>
                    </div>

                    <!-- Inner list container with flex-1 overflow-y-auto -->
                    <div class="space-y-2 max-h-60 lg:max-h-none lg:flex-1 lg:min-h-0 overflow-y-auto pr-1">
                        @forelse ($todayLeaves as $item)
                                    <!-- Inner Staff Leave Ticket (Standardized card item) -->
                                    <div class="p-2.5 rounded-lg bg-gray-50 border border-gray-200 flex items-start justify-between gap-2 hover:border-red-300 transition-colors shadow-xs">
                                        <div class="min-w-0">
                                            <p class="text-xs md:text-sm font-bold text-gray-900 truncate">{{ $item['applicantName'] }}</p>
                                             <p class="text-[11px] md:text-xs font-semibold text-gray-700 mt-0.5 truncate">{{ $item['department'] }}</p>
                                            @if (($item['details'] ?? '') !== '')
                                                <p class="text-[10px] md:text-[11px] text-gray-700 italic mt-0.5 truncate">"{{ $item['details'] }}"</p>
                                            @endif
                                        </div>
                                        <span class="shrink-0 text-[11px] font-bold px-1.5 py-0.5 rounded {{ $item['badgeBg'] }}">
                                            {{ $item['badgeText'] }}
                                        </span>
                                    </div>
                                @empty
                                <div class="p-3 text-center text-gray-700 text-xs font-medium italic bg-gray-50 rounded-lg border border-gray-200">
                                    All staff members are available on duty today.
                                </div>
                            @endforelse
                    </div>
                </div>

                <!-- Card 2: "Activity Movement" list wrapper (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
                <div class="bg-white border border-gray-200 rounded-xl p-3 shadow-sm flex flex-col h-auto lg:h-full lg:flex-1 lg:min-h-0 lg:overflow-hidden">
                    <div class="flex items-center justify-between pb-2 border-b border-gray-200 mb-1.5 shrink-0">
                        <div class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-indigo-700 text-[19px]">work</span>
                            <h3 class="text-xs md:text-sm font-bold uppercase tracking-wider text-gray-900">Activity Movement</h3>
                        </div>
                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 border border-indigo-300 font-mono">{{ count($todayActivities) }}</span>
                    </div>

                    <!-- Inner list container with flex-1 overflow-y-auto -->
                    <div class="space-y-2 max-h-60 lg:max-h-none lg:flex-1 lg:min-h-0 overflow-y-auto pr-1">
                        @forelse ($todayActivities as $item)
                                    <div class="p-2.5 rounded-lg bg-gray-50 border border-gray-200 flex items-start justify-between gap-2 hover:border-gray-300 transition-colors">
                                        <div class="min-w-0">
                                            <p class="text-xs md:text-sm font-bold text-gray-900 truncate">{{ $item['applicantName'] }}</p>
                                            <p class="text-[11px] md:text-xs font-semibold text-gray-700 mt-0.5 truncate">{{ $item['department'] }}</p>
                                            @if (($item['activityTitle'] ?? '') !== '')
                                                <p class="text-[10px] md:text-[11px] text-indigo-800 font-medium mt-0.5 truncate">{{ $item['activityTitle'] }}</p>
                                            @endif
                                            @if (($item['activityTitle'] ?? '') === '' && ($item['details'] ?? '') !== '')
                                                <p class="text-[10px] md:text-[11px] text-indigo-800 font-medium mt-0.5 truncate">{{ $item['details'] }}</p>
                                            @endif
                                        </div>
                                        <span class="shrink-0 text-[11px] font-bold px-1.5 py-0.5 rounded {{ $item['badgeBg'] }}">
                                            {{ $item['badgeText'] ?: $item['typeLabel'] }}
                                        </span>
                                    </div>
                                @empty
                                <div class="p-3 text-center text-gray-700 text-xs font-medium italic bg-gray-50 rounded-lg border border-gray-200">
                                    No employees currently on scheduled activities today.
                                </div>
                            @endforelse
                    </div>
                </div>

                <!-- Auto-refresh Notice Footer (Standardized: bg-white border border-gray-200 rounded-xl shadow-sm) -->
                <div class="px-3 py-1.5 rounded-xl bg-white border border-gray-200 shadow-sm flex items-center justify-between text-[11px] md:text-xs font-semibold text-gray-700 font-mono shrink-0">
                    <span class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[14px] text-red-700 animate-spin">sync</span>
                        Auto-refreshes every 1 minute
                    </span>
                    <span id="nextRefreshCountdown" class="font-extrabold text-gray-900">60s</span>
                </div>

            </aside>
        </div>
    </main>

    <!-- ─────────────────────────────────────────────────────────────
         MODAL 1: DAILY ABSENCE & ACTIVITY ROSTER (ON DAY CELL CLICK)
         ───────────────────────────────────────────────────────────── -->
    <div id="dayRosterModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm transition-opacity" role="dialog" aria-modal="true">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl mx-4 overflow-hidden flex flex-col border border-gray-200 max-h-[85vh]">
            <!-- Header -->
            <div class="flex justify-between items-center px-6 py-4 border-b border-gray-200 bg-gray-50/80">
                <div class="flex flex-col">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-red-700">Daily Absence &amp; Activity Roster</span>
                    <h3 id="rosterModal-headerDate" class="font-bold text-gray-900 text-base md:text-lg">Staff Out-of-Office &amp; Activity</h3>
                </div>
                <button type="button" onclick="closeDayRosterModal()" class="text-gray-400 hover:text-gray-700 transition-colors p-1.5 rounded-lg hover:bg-gray-100">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>
            <!-- Body: Clean list/table -->
            <div class="p-6 flex-1 overflow-y-auto">
                <div id="rosterModal-content" class="flex flex-col gap-2.5">
                    <!-- Populated dynamically by openDayRosterModal(dateStr) -->
                </div>
                <!-- Empty State -->
                <div id="rosterModal-empty" class="hidden py-12 flex flex-col items-center justify-center text-center">
                    <div class="w-14 h-14 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mb-3 border border-emerald-200">
                        <span class="material-symbols-outlined text-[28px]">domain_verification</span>
                    </div>
                    <p class="font-bold text-gray-900 text-sm md:text-base">All staff are scheduled in-office on this day.</p>
                    <p class="text-xs text-gray-500 mt-1">No approved leaves, external meetings, trainings, or outstation activities recorded.</p>
                </div>
            </div>
            <!-- Footer -->
            <div class="px-6 py-3 border-t border-gray-200 bg-gray-50 flex justify-between items-center text-xs text-gray-500">
                <span id="rosterModal-counter" class="font-semibold text-gray-700">0 staff members out-of-office</span>
                <button type="button" onclick="closeDayRosterModal()" class="px-4 py-1.5 bg-gray-200 hover:bg-gray-300 text-gray-800 rounded-lg text-xs font-bold transition-colors">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────────
         MODAL 2: DETAILED APPLICATION DRILL-DOWN (FROM MODAL 1 OR EVENT CLICK)
         ───────────────────────────────────────────────────────────── -->
    <div id="calendarEventModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm transition-opacity" role="dialog" aria-modal="true">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 overflow-hidden flex flex-col border border-gray-200">
            <!-- Header -->
            <div class="flex justify-between items-center px-5 py-4 border-b border-gray-200 bg-gray-50/80">
                <div class="flex items-center gap-2">
                    <span id="calModal-badge" class="px-2 py-0.5 rounded text-xs font-bold bg-indigo-600 text-white">Event</span>
                    <h3 id="calModal-title" class="font-bold text-gray-900 text-sm truncate max-w-[230px]">Event Details</h3>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span> Approved
                    </span>
                    <button type="button" onclick="closeCalendarEventModal()" class="text-gray-400 hover:text-gray-700 transition-colors">
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>
            </div>
            <!-- Body -->
            <div class="p-5 flex flex-col gap-3 text-xs">
                <!-- Employee & Department -->
                <div class="bg-gray-50 p-3 rounded-xl border border-gray-200 flex justify-between items-center">
                    <div>
                        <span class="text-[10px] font-bold text-gray-400 uppercase block mb-0.5">Staff Member</span>
                        <p id="calModal-person" class="font-bold text-gray-900 text-sm">John Doe</p>
                        <p id="calModal-department" class="text-gray-500 text-xs">General</p>
                    </div>
                    <div>
                        <span id="calModal-categoryPill" class="text-xs font-semibold px-2.5 py-1 rounded-md bg-gray-200 text-gray-800">Leave</span>
                    </div>
                </div>

                <!-- Date & Time -->
                <div class="grid grid-cols-2 gap-2">
                    <div class="bg-gray-50 p-3 rounded-xl border border-gray-200">
                        <span class="text-[10px] font-bold text-gray-400 uppercase block mb-1">Date / Range</span>
                        <span id="calModal-date" class="font-semibold text-gray-800">2026-10-15</span>
                    </div>
                    <div class="bg-gray-50 p-3 rounded-xl border border-gray-200">
                        <span class="text-[10px] font-bold text-gray-400 uppercase block mb-1">Time / Duration</span>
                        <span id="calModal-time" class="font-semibold text-gray-800">All Day</span>
                    </div>
                </div>

                <!-- Location & Client (for activities) -->
                <div id="calModal-loc-container" class="hidden grid grid-cols-2 gap-2">
                    <div class="bg-gray-50 p-3 rounded-xl border border-gray-200">
                        <span class="text-[10px] font-bold text-gray-400 uppercase block mb-1">Location</span>
                        <span id="calModal-location" class="font-semibold text-gray-800">—</span>
                    </div>
                    <div class="bg-gray-50 p-3 rounded-xl border border-gray-200">
                        <span class="text-[10px] font-bold text-gray-400 uppercase block mb-1">Client</span>
                        <span id="calModal-client" class="font-semibold text-gray-800">—</span>
                    </div>
                </div>

                <!-- Description / Remarks -->
                <div>
                    <span class="text-[10px] font-bold text-gray-400 uppercase block mb-1">Reason / Remarks / Details</span>
                    <div id="calModal-details" class="p-3 bg-gray-50 rounded-xl border border-gray-200 text-gray-700 break-words leading-relaxed">
                        No details provided.
                    </div>
                </div>
            </div>
            <!-- Footer -->
            <div class="px-5 py-3 border-t border-gray-200 bg-gray-50 flex justify-between items-center">
                <button type="button" id="calModal-backBtn" onclick="backToDayRoster()" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-lg text-xs font-bold transition-colors flex items-center gap-1.5 border border-gray-200">
                    <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                    Back to Day Roster
                </button>
                <button type="button" onclick="closeCalendarEventModal()" class="px-4 py-1.5 bg-gray-200 hover:bg-gray-300 text-gray-800 rounded-lg text-xs font-bold transition-colors">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────────
         SCRIPTS: LIVE CLOCK & FULLCALENDAR INITIALIZATION (TASKS 2 & 3)
         ───────────────────────────────────────────────────────────── -->
    <script>
        // ─── 1. LIVE CLOCK WIDGET (TASK 2) ──────────────────────────
        function updateLiveClock() {
            const now = new Date();

            // Days & Months
            const days = ['SUNDAY', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];
            const months = ['JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'];

            const dayName = days[now.getDay()];
            const dateStr = String(now.getDate()).padStart(2, '0') + ' ' + months[now.getMonth()] + ' ' + now.getFullYear();

            // Hours, Minutes, Seconds, AM/PM
            let hours = now.getHours();
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            const ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12;
            hours = hours ? hours : 12; // 0 becomes 12
            const hoursStr = String(hours).padStart(2, '0');

            const timeStr = hoursStr + ':' + minutes + ':' + seconds + ' ' + ampm;

            const dayEl = document.getElementById('liveDay');
            const dateEl = document.getElementById('liveDate');
            const timeEl = document.getElementById('liveTime');

            if (dayEl) dayEl.textContent = dayName;
            if (dateEl) dateEl.textContent = dateStr;
            if (timeEl) timeEl.textContent = timeStr;
        }

        // Run immediately and then tick every 1000ms
        updateLiveClock();
        setInterval(updateLiveClock, 1000);

        // ─── 2. 15-MINUTE AUTO REFRESH COUNTDOWN (TASK 4) ───────────
        let secondsLeft = 60;
        setInterval(function() {
            secondsLeft--;
            if (secondsLeft <= 0) {
                window.location.reload();
            } else {
                const countdownEl = document.getElementById('nextRefreshCountdown');
                if (countdownEl) {
                    const m = Math.floor(secondsLeft / 60);
                    const s = secondsLeft % 60;
                    countdownEl.textContent = m + 'm ' + String(s).padStart(2, '0') + 's';
                }
            }
        }, 1000);

        // ─── 3. FULLCALENDAR INITIALIZATION (DESKTOP ONLY — TASK 3) ───
        let desktopCalendarInstance = null;

        function addOneDay(dateStr) {
            if (!dateStr) return '';
            const d = new Date(dateStr.substring(0, 10) + 'T00:00:00');
            if (isNaN(d.getTime())) return dateStr.substring(0, 10);
            d.setDate(d.getDate() + 1);
            return formatDateLocal(d);
        }

        function subtractOneDay(dateStr) {
            if (!dateStr) return '';
            const d = new Date(dateStr.substring(0, 10) + 'T00:00:00');
            if (isNaN(d.getTime())) return dateStr.substring(0, 10);
            d.setDate(d.getDate() - 1);
            return formatDateLocal(d);
        }

        function getInclusiveDateRange(ev) {
            if (!ev) return { startDate: '', endDate: '' };
            const props = ev.extendedProps || {};
            let startRaw = props.startDate || ev.startDate || ev.start_date || props.date || ev.startStr || ev.start || '';
            let startStr = startRaw instanceof Date
                ? formatDateLocal(startRaw)
                : String(startRaw).substring(0, 10);

            let endRaw = props.endDate || ev.endDate || ev.end_date || '';
            let endStr = '';
            if (endRaw) {
                endStr = endRaw instanceof Date
                    ? formatDateLocal(endRaw)
                    : String(endRaw).substring(0, 10);
            } else if (ev.endStr || ev.end) {
                const rawFcEnd = ev.endStr ? ev.endStr : formatDateLocal(ev.end);
                const fcEndDate = String(rawFcEnd).substring(0, 10);
                const isAllDay = typeof ev.allDay !== 'undefined' ? ev.allDay : true;
                if (isAllDay && fcEndDate && fcEndDate > startStr) {
                    endStr = subtractOneDay(fcEndDate);
                } else {
                    endStr = fcEndDate;
                }
            }

            if (!endStr || endStr < startStr) {
                endStr = startStr;
            }
            return { startDate: startStr, endDate: endStr };
        }

        function expandEventsForCalendarGrid(rawEvents) {
            const expanded = [];
            (rawEvents || []).forEach(function(event) {
                const range = getInclusiveDateRange(event);
                const startDate = range.startDate;
                const endDate = range.endDate;
                if (!startDate) return;

                const isAllDay = typeof event.allDay !== 'undefined' ? event.allDay : true;
                const baseProps = event.extendedProps || {};
                const dateRangeLabel = startDate === endDate ? startDate : (startDate + ' to ' + endDate);

                // Multi-day entries expand into per-day instances so every day cell renders a pill
                if (isAllDay && endDate && endDate > startDate) {
                    let curr = startDate;
                    let guard = 0;
                    while (curr <= endDate && guard < 366) {
                        expanded.push({
                            ...event,
                            id: String(event.id) + '_' + curr,
                            title: event.title,
                            start: curr,
                            end: null,
                            allDay: true,
                            className: event.cssClass || event.className || '',
                            extendedProps: {
                                ...baseProps,
                                originalId: event.id,
                                startDate: startDate,
                                endDate: endDate,
                                dateRange: dateRangeLabel,
                                date: curr
                            }
                        });
                        curr = addOneDay(curr);
                        guard++;
                    }
                } else {
                    const startVal = event.start || startDate;
                    expanded.push({
                        ...event,
                        title: event.title,
                        start: startVal,
                        end: isAllDay ? null : (event.end || null),
                        allDay: isAllDay,
                        className: event.cssClass || event.className || '',
                        extendedProps: {
                            ...baseProps,
                            originalId: event.id,
                            startDate: startDate,
                            endDate: endDate,
                            dateRange: dateRangeLabel,
                            date: startDate
                        }
                    });
                }
            });
            return expanded;
        }

        function initDesktopCalendar() {
            if (desktopCalendarInstance) return;
            const calendarEl = document.getElementById('calendar');
            if (!calendarEl) return;

            const calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                views: {
                    dayGridMonth: {
                        fixedWeekCount: true, // Forces exact 6 weeks (42 cells) specifically for Month View
                        buttonText: 'Month'
                    },
                    dayGridWeek: {
                        buttonText: 'Week'
                    }
                },
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,dayGridWeek'
                },
                height: 'auto',
                contentHeight: 'auto',
                expandRows: false,
                handleWindowResize: true,
                events: expandEventsForCalendarGrid(window.rawCalendarEvents),
                dayMaxEvents: false,
                datesSet: function(info) {
                    setTimeout(applyCalendarGridOverflowBadges, 0);
                },
                eventsSet: function(info) {
                    setTimeout(applyCalendarGridOverflowBadges, 0);
                },
                displayEventTime: false,
                dateClick: function(info) {
                    openDayRosterModal(info.dateStr);
                },
                eventClick: function(info) {
                    if (info.jsEvent) {
                        info.jsEvent.stopPropagation();
                    }
                    const props = info.event.extendedProps || {};
                    const dStr = info.event.startStr ? info.event.startStr.split('T')[0] : (props.date || null);
                    if (dStr) {
                        currentRosterDate = dStr;
                    }
                    openCalendarEventModal(info.event, Boolean(dStr));
                },
                /* ─── Task 2 & Task 3: Two-Line High-Contrast Event Badge Renderer ─── */
                eventContent: function(arg) {
                    const event = arg.event;
                    const props = event.extendedProps || {};
                    const leaveType = (props.leaveType || '').toUpperCase();
                    const isAct = Boolean(props.isActivity || leaveType === 'ACTIVITY');
                    const isHol = Boolean(props.isHoliday || leaveType === 'HOLIDAY');

                    // 1. Identity (Employee Name / Holiday Title)
                    let employeeName = '';
                    if (isHol) {
                        let hName = props.details || event.title || 'Public Holiday';
                        employeeName = hName.replace(/^\[Holiday\]\s*/i, '').trim();
                    } else if (props.applicantName && props.applicantName.trim()) {
                        employeeName = props.applicantName.trim();
                    } else {
                        let t = event.title || 'Employee';
                        t = t.replace(/^\[[^\]]+\]\s*/, '');
                        t = t.replace(/\s*-[^-]+$/, '');
                        t = t.replace(/\s*\([^)]*\)$/, '');
                        employeeName = t.trim() || 'Employee';
                    }

                    // 2. Mini Type Badge Code
                    let typeBadge = '';
                    if (isHol) {
                        typeBadge = 'Holiday';
                    } else if (isAct) {
                        typeBadge = props.categoryLabel || props.category || 'Meeting';
                    } else if (leaveType === 'MC') {
                        typeBadge = 'MC';
                    } else if (leaveType === 'EL') {
                        typeBadge = 'EL';
                    } else if (leaveType === 'UL') {
                        typeBadge = 'UL';
                    } else if (leaveType === 'HL') {
                        typeBadge = 'HL';
                    } else if (leaveType === 'OUTSTATION' || leaveType === 'MILEAGE') {
                        typeBadge = 'Outstation';
                    } else {
                        typeBadge = 'AL';
                    }

                    // 3. Line 2 (Details / Time)
                    let line2 = '';
                    if (isHol) {
                        line2 = 'National Public Holiday';
                    } else if (isAct) {
                        // For Activities: Time + Title (e.g., 9:00 AM • Tech Staff Sync)
                        let timeStr = '';
                        if (props.formattedTime && props.formattedTime !== 'All Day') {
                            timeStr = props.formattedTime;
                        } else if (props.startTime) {
                            timeStr = props.startTime;
                            if (props.endTime) timeStr += ' - ' + props.endTime;
                        }

                        let title = props.activityTitle || props.description || event.title || 'Activity';
                        title = title.replace(/^\[[^\]]+\]\s*/, '').trim();
                        if (props.applicantName && title.startsWith(props.applicantName)) {
                            title = title.substring(props.applicantName.length).replace(/^\s*-\s*/, '').trim();
                        }

                        if (timeStr && title) {
                            line2 = timeStr + ' \u2022 ' + title;
                        } else if (timeStr) {
                            line2 = timeStr;
                        } else {
                            line2 = title || 'Activity';
                        }
                    } else if (leaveType === 'OUTSTATION' || leaveType === 'MILEAGE') {
                        const dest = (props.details || props.description || '').replace(/^Destination:\s*/i, '').trim();
                        const dept = props.department || '';
                        if (dest && dept) {
                            line2 = dept + ' \u2022 ' + dest;
                        } else if (dest) {
                            line2 = dest;
                        } else if (dept) {
                            line2 = dept + ' \u2022 Outstation';
                        } else {
                            line2 = 'Outstation Travel';
                        }
                    } else {
                        // For Leaves: Leave remark or department if available (e.g., Management • Family Matter)
                        const dept = props.department || '';
                        const remark = (props.details || props.description || '').trim();
                        if (dept && remark) {
                            line2 = dept + ' \u2022 ' + remark;
                        } else if (remark) {
                            line2 = remark;
                        } else if (dept) {
                            line2 = dept + ' \u2022 ' + (props.typeLabel || 'Leave');
                        } else {
                            line2 = props.typeLabel || 'Approved Leave';
                        }
                    }

                    // 4. Task 3: Compact Uniform Badge Sizing for Fixed 120px Grid Cells
                    let containerClass = '';
                    let badgeClass = '';
                    let nameClass = '';

                    if (isHol) {
                        containerClass = 'bg-red-50 border-l-2 border-red-500 text-red-900';
                        badgeClass = 'bg-red-500 text-white';
                        nameClass = 'text-red-950 font-medium';
                    } else if (isAct) {
                        containerClass = 'bg-indigo-50 border-l-2 border-indigo-500 text-indigo-900';
                        badgeClass = 'bg-indigo-500 text-white';
                        nameClass = 'text-indigo-950 font-medium';
                    } else if (leaveType === 'MC') {
                        containerClass = 'bg-rose-50 border-l-2 border-rose-500 text-rose-900';
                        badgeClass = 'bg-rose-500 text-white';
                        nameClass = 'text-rose-950 font-medium';
                    } else if (leaveType === 'EL') {
                        containerClass = 'bg-amber-50 border-l-2 border-amber-500 text-amber-900';
                        badgeClass = 'bg-amber-500 text-white';
                        nameClass = 'text-amber-950 font-medium';
                    } else if (leaveType === 'OUTSTATION' || leaveType === 'MILEAGE') {
                        containerClass = 'bg-sky-50 border-l-2 border-sky-500 text-sky-900';
                        badgeClass = 'bg-sky-500 text-white';
                        nameClass = 'text-sky-950 font-medium';
                    } else {
                        // Annual Leave (AL) - Task 1: green AL boxes
                        containerClass = 'bg-green-50 border-l-2 border-green-500';
                        badgeClass = 'bg-green-500 text-white';
                        nameClass = 'text-gray-700 font-medium';
                    }

                    function esc(s) {
                        if (!s) return '';
                        return String(s)
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#39;');
                    }

                    const tooltipTitle = esc(employeeName + (line2 ? ' • ' + line2 : '') + ' (' + typeBadge + ')');

                    // 3. The Tag: flex-shrink-0 prevents crushing, h-5 forces exact height
                    const html = 
                        '<div class="flex-shrink-0 h-5 px-1.5 flex items-center justify-between ' + containerClass + ' rounded w-full cursor-pointer select-none" title="' + tooltipTitle + '">' +
                            '<span class="text-[10px] font-medium ' + nameClass + ' truncate w-3/4 leading-tight">' + esc(employeeName) + '</span>' +
                            '<span class="text-[9px] font-bold ' + badgeClass + ' px-1 rounded shrink-0 leading-tight">' + esc(typeBadge) + '</span>' +
                        '</div>';

                    return { html: html };
                },
                dayCellDidMount: function(arg) {
                    if (arg.el) {
                        arg.el.classList.add('relative', 'align-top');
                    }
                    const frame = arg.el.querySelector('.fc-daygrid-day-frame');
                    if (frame) {
                        frame.classList.remove('justify-center', 'items-center', 'my-auto');
                        frame.classList.add('flex', 'flex-col', 'justify-start', 'items-stretch', 'relative');
                    }
                    const top = arg.el.querySelector('.fc-daygrid-day-top');
                    if (top) {
                        top.classList.add('text-right', 'text-sm', 'text-gray-500', 'font-medium', 'mb-1');
                    }
                    const events = arg.el.querySelector('.fc-daygrid-day-events');
                    if (events) {
                        events.classList.remove('my-auto', 'justify-center', 'items-center');
                        events.classList.add('flex', 'flex-col', 'gap-1', 'overflow-hidden', 'h-[46px]', 'w-full', 'px-1');
                        // Purge any stray elements inside the tags container
                        const strays = events.querySelectorAll('.fc-daygrid-day-bottom, .fc-daygrid-more-link');
                        strays.forEach(s => s.remove());
                    }
                },
                eventDidMount: function(info) {
                    // Custom tooltip / native title hover for event details
                    const props = info.event.extendedProps || {};
                    let tooltipText = info.event.title;
                    if (props.isActivity) {
                        const cat = props.categoryLabel || props.category || 'Activity';
                        const actTitle = props.activityTitle || info.event.title;
                        tooltipText = '[' + cat + '] ' + actTitle;
                        if (props.applicantName) tooltipText += '\nEmployee: ' + props.applicantName;
                        if (props.department) tooltipText += ' (' + props.department + ')';
                        if (props.formattedTime && props.formattedTime !== 'All Day') {
                            tooltipText += '\nTime: ' + props.formattedTime;
                        } else if (props.startTime || props.endTime) {
                            tooltipText += '\nTime: ' + (props.startTime || '') + (props.endTime ? ' - ' + props.endTime : '');
                        }
                        if (props.location) tooltipText += '\nLocation: ' + props.location;
                        if (props.clientName) tooltipText += '\nClient: ' + props.clientName;
                        if (props.description || props.details) tooltipText += '\nDetails: ' + (props.description || props.details);
                    } else if (props.isHoliday) {
                        tooltipText = 'Public Holiday: ' + (props.details || info.event.title);
                    } else {
                        if (props.department) tooltipText += ' [' + props.department + ']';
                        if (props.typeLabel) tooltipText += ' - ' + props.typeLabel;
                        if (props.details) tooltipText += ' (' + props.details + ')';
                    }
                    info.el.setAttribute('title', tooltipText);
                }
            });

            desktopCalendarInstance = calendar;
            window.calendarInstance = calendar;
            calendar.render();
            setTimeout(applyCalendarGridOverflowBadges, 50);
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Raw events data parsed from server-side JSON
            let rawEvents = [];
            try {
                rawEvents = {!! \Illuminate\Support\Js::encode($events) !!};
            } catch (err) {
                console.error("Failed to parse calendar events JSON:", err);
                rawEvents = [];
            }
            window.rawCalendarEvents = rawEvents;

            // Task 3: Strictly only fire FullCalendar on desktop
            if (window.innerWidth >= 768) {
                initDesktopCalendar();
            }

            // Always initialize the bespoke mobile calendar component
            initMobileCalendar();

            window.addEventListener('resize', function() {
                if (window.innerWidth >= 768) {
                    initDesktopCalendar();
                }
            });
        });

        /**
         * Strict DOM Skeleton day rendering loop
         * 1. Parent Cell: relative h-24 p-1 border border-gray-200 align-top
         * 2. Tags Container: flex flex-col gap-1 overflow-hidden h-[46px] w-full px-1
         * 3. Tag: flex-shrink-0 h-5 px-1.5 flex items-center justify-between bg-green-50 border-l-2 border-green-500 rounded w-full
         * 4. Badge: absolute bottom-1 right-1 text-[10px] font-bold text-gray-500 bg-gray-100 px-1.5 py-0.5 rounded border border-gray-200 shadow-sm z-10
         */
        function renderDayLeaves(dayCellElement, dayLeaves) {
            if (!dayCellElement || !dayLeaves) return;

            // 1. The Parent Cell: Must be relative, align-top (if table), and fixed height
            dayCellElement.classList.add('relative', 'h-24', 'p-1', 'border', 'border-gray-200', 'align-top');

            const totalLeaves = dayLeaves.length;

            // Date Number
            let dateEl = dayCellElement.querySelector('.day-date-number');
            if (!dateEl) {
                dateEl = document.createElement('div');
                dateEl.className = 'day-date-number text-right text-sm text-gray-500 font-medium mb-1';
                dateEl.textContent = dayCellElement.getAttribute('data-day') || '24';
                dayCellElement.appendChild(dateEl);
            }

            // 2. The Tags Container: Fixed max-height, hide any overflow
            let tagsContainer = dayCellElement.querySelector('.leave-tags-container');
            if (!tagsContainer) {
                tagsContainer = document.createElement('div');
                tagsContainer.className = 'leave-tags-container flex flex-col gap-1 overflow-hidden h-[46px] w-full px-1';
                dayCellElement.appendChild(tagsContainer);
            }
            tagsContainer.innerHTML = '';

            // LOOP: Only check index < 2
            dayLeaves.forEach((leave, idx) => {
                if (idx < 2) {
                    // 3. The Tag: flex-shrink-0 prevents crushing, h-5 forces exact height
                    const itemEl = document.createElement('div');
                    itemEl.className = 'flex-shrink-0 h-5 px-1.5 flex items-center justify-between bg-green-50 border-l-2 border-green-500 rounded w-full';
                    
                    const staffName = leave.staffName || leave.applicantName || leave.title || 'Haris Farhan...';
                    const leaveType = leave.type || leave.leaveType || 'AL';

                    itemEl.innerHTML = 
                        '<span class="text-[10px] font-medium text-gray-700 truncate w-3/4">' + escapeHtml(staffName) + '</span>' +
                        '<span class="text-[9px] font-bold text-white bg-green-500 px-1 rounded">' + escapeHtml(leaveType) + '</span>';
                    
                    tagsContainer.appendChild(itemEl);
                }
            });

            // 4. The Badge: Absolute positioning pulls it out of the layout flow completely
            const prevBadge = dayCellElement.querySelector('.leave-overflow-badge');
            if (prevBadge) prevBadge.remove();

            if (totalLeaves > 2) {
                const excessCount = totalLeaves - 2;
                const badge = document.createElement('div');
                badge.className = 'leave-overflow-badge absolute bottom-1 right-1 text-[10px] font-bold text-gray-500 bg-gray-100 px-1.5 py-0.5 rounded border border-gray-200 shadow-sm z-10';
                badge.textContent = '+' + excessCount + ' more';
                dayCellElement.appendChild(badge);
            }
        }

        function renderCalendarDayLeaves(cellElement, dayLeaves) {
            renderDayLeaves(cellElement, dayLeaves);
        }

        /**
         * Applies the "+X more" badge across all month day cells in FullCalendar
         * and ensures the first 2 event harnesses are never hidden or crushed.
         */
        function applyCalendarGridOverflowBadges() {
            const calendarEl = document.getElementById('calendar');
            if (!calendarEl || !window.rawCalendarEvents) return;

            const dayCells = calendarEl.querySelectorAll('.fc-daygrid-day');
            dayCells.forEach(cell => {
                cell.classList.add('relative', 'align-top');
                const frame = cell.querySelector('.fc-daygrid-day-frame') || cell;
                frame.classList.add('relative');

                const events = cell.querySelector('.fc-daygrid-day-events');
                if (events) {
                    // Task 1: Purge any stray element inside the tag container
                    const strays = events.querySelectorAll('.fc-daygrid-day-bottom, .fc-daygrid-more-link');
                    strays.forEach(s => s.remove());
                }

                const dateStr = cell.getAttribute('data-date');
                if (!dateStr) return;

                // Pre-truncation count of leaves on this day
                const dayLeaves = window.rawCalendarEvents.filter(ev => isEventOnDate(ev, dateStr));
                const totalLeaves = dayLeaves.length;

                // Explicitly force first 2 harnesses to ALWAYS remain visible (never collapsed/hidden)
                const harnesses = frame.querySelectorAll('.fc-daygrid-event-harness');
                harnesses.forEach((h, idx) => {
                    if (idx < 2) {
                        h.classList.remove('fc-daygrid-event-harness-hidden');
                        h.style.display = 'block';
                        h.style.visibility = 'visible';
                        h.style.height = '20px';
                        h.style.minHeight = '20px';
                        h.style.maxHeight = '20px';
                    } else {
                        h.classList.add('fc-daygrid-event-harness-hidden');
                        h.style.display = 'none';
                        h.style.height = '0';
                    }
                });

                // Remove previous manual badge or stray fcMore
                const oldBadges = frame.querySelectorAll('.leave-overflow-badge, .fc-daygrid-more-link, .fc-daygrid-day-bottom');
                oldBadges.forEach(b => b.remove());

                if (totalLeaves > 2) {
                    const excessCount = totalLeaves - 2;
                    // Preserve the real badge: sitting cleanly at the bottom right of the cell (frame)
                    const badge = document.createElement('div');
                    badge.className = 'leave-overflow-badge absolute bottom-1 right-1 text-[10px] font-bold text-gray-500 bg-gray-100 px-1.5 py-0.5 rounded border border-gray-200 shadow-sm z-10 cursor-pointer hover:bg-gray-200 transition-colors';
                    badge.textContent = '+' + excessCount + ' more';
                    badge.onclick = function(e) {
                        e.stopPropagation();
                        openDayRosterModal(dateStr);
                    };
                    frame.appendChild(badge);
                }
            });
        }

        // ─── 4. TWO-TIER CALENDAR MODAL FUNCTIONS (TASK 1.2) ──────────────
        let currentRosterDate = null;
        let currentRosterEvents = [];

        function escapeHtml(s) {
            if (!s) return '';
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatRosterDateHeader(dateStr) {
            if (!dateStr) return 'Staff Out-of-Office & Activity';
            try {
                const parts = dateStr.split('-');
                const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
                const options = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
                const formatted = d.toLocaleDateString('en-GB', options);
                return 'Staff Out-of-Office & Activity \u2014 ' + formatted;
            } catch (err) {
                return 'Staff Out-of-Office & Activity \u2014 ' + dateStr;
            }
        }

        function formatDateLocal(d) {
            if (!d) return '';
            if (typeof d === 'string') return d.split('T')[0];
            const year = d.getFullYear();
            const month = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return year + '-' + month + '-' + day;
        }

        // ─── 5. BESPOKE MOBILE CALENDAR IMPLEMENTATION (TASKS 2 & 3) ───
        let mobileCurrentBaseDate = new Date();
        let mobileSelectedDateStr = formatDateLocal(new Date());

        function initMobileCalendar() {
            renderMobileRibbon();
            selectMobileDate(mobileSelectedDateStr);
        }

        function goToMobileToday() {
            mobileCurrentBaseDate = new Date();
            mobileSelectedDateStr = formatDateLocal(new Date());
            renderMobileRibbon();
            selectMobileDate(mobileSelectedDateStr);
        }

        function navigateMobileDays(offsetDays) {
            const d = new Date(mobileCurrentBaseDate);
            d.setDate(d.getDate() + offsetDays);
            mobileCurrentBaseDate = d;
            renderMobileRibbon();
            selectMobileDate(formatDateLocal(mobileCurrentBaseDate));
        }

        function checkDateHasEvents(dateStr) {
            if (!window.rawCalendarEvents || !window.rawCalendarEvents.length) return false;
            for (let i = 0; i < window.rawCalendarEvents.length; i++) {
                if (isEventOnDate(window.rawCalendarEvents[i], dateStr)) return true;
            }
            return false;
        }

        function isEventOnDate(ev, dateStr) {
            if (!ev || !dateStr) return false;
            const range = getInclusiveDateRange(ev);
            if (!range.startDate) return false;

            // In HRMS, leave start_date and end_date are inclusive calendar dates
            return dateStr >= range.startDate && dateStr <= range.endDate;
        }

        function renderMobileRibbon() {
            const ribbonEl = document.getElementById('mobile-date-ribbon');
            if (!ribbonEl) return;

            ribbonEl.innerHTML = '';
            const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            const todayStr = formatDateLocal(new Date());

            const baseDate = new Date(mobileCurrentBaseDate);
            baseDate.setHours(0, 0, 0, 0);

            for (let i = 0; i < 14; i++) {
                const d = new Date(baseDate);
                d.setDate(baseDate.getDate() + i);
                const dStr = formatDateLocal(d);
                const dayName = dayNames[d.getDay()];
                const dateNum = String(d.getDate()).padStart(2, '0');
                const isActive = (dStr === mobileSelectedDateStr);
                const isToday = (dStr === todayStr);
                const hasEvents = checkDateHasEvents(dStr);

                const card = document.createElement('div');
                card.setAttribute('data-date', dStr);
                card.className = isActive 
                    ? 'snap-start shrink-0 w-14 py-2 px-1 rounded-xl bg-red-600 text-white shadow-md flex flex-col items-center justify-center cursor-pointer transition-all scale-105 border border-red-700'
                    : (isToday 
                        ? 'snap-start shrink-0 w-14 py-2 px-1 rounded-xl bg-red-50 hover:bg-red-100 text-red-900 border border-red-300 flex flex-col items-center justify-center cursor-pointer transition-all'
                        : 'snap-start shrink-0 w-14 py-2 px-1 rounded-xl bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 flex flex-col items-center justify-center cursor-pointer transition-all');

                let dotHtml = '';
                if (hasEvents) {
                    dotHtml = isActive 
                        ? '<span class="w-1.5 h-1.5 rounded-full bg-white mt-1 shrink-0"></span>'
                        : '<span class="w-1.5 h-1.5 rounded-full bg-red-600 mt-1 shrink-0"></span>';
                } else {
                    dotHtml = '<span class="w-1.5 h-1.5 rounded-full bg-transparent mt-1 shrink-0"></span>';
                }

                const dayColorClass = isActive ? 'text-red-100' : (isToday ? 'text-red-700 font-extrabold' : 'text-gray-500');
                const numColorClass = isActive ? 'text-white' : (isToday ? 'text-red-900 font-black' : 'text-gray-900');

                card.innerHTML = 
                    '<span class="text-[10px] font-bold uppercase tracking-wider ' + dayColorClass + '">' + dayName + '</span>' +
                    '<span class="text-lg font-black leading-tight ' + numColorClass + '">' + dateNum + '</span>' +
                    dotHtml;

                card.addEventListener('click', function() {
                    selectMobileDate(dStr);
                });

                ribbonEl.appendChild(card);
            }
        }

        function selectMobileDate(dateStr) {
            mobileSelectedDateStr = dateStr;

            // Update Ribbon active card styles
            const ribbonEl = document.getElementById('mobile-date-ribbon');
            if (ribbonEl) {
                const cards = ribbonEl.querySelectorAll('[data-date]');
                const todayStr = formatDateLocal(new Date());
                cards.forEach(card => {
                    const d = card.getAttribute('data-date');
                    const isActive = (d === dateStr);
                    const isToday = (d === todayStr);
                    const hasEvents = checkDateHasEvents(d);

                    card.className = isActive 
                        ? 'snap-start shrink-0 w-14 py-2 px-1 rounded-xl bg-red-600 text-white shadow-md flex flex-col items-center justify-center cursor-pointer transition-all scale-105 border border-red-700'
                        : (isToday 
                            ? 'snap-start shrink-0 w-14 py-2 px-1 rounded-xl bg-red-50 hover:bg-red-100 text-red-900 border border-red-300 flex flex-col items-center justify-center cursor-pointer transition-all'
                            : 'snap-start shrink-0 w-14 py-2 px-1 rounded-xl bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 flex flex-col items-center justify-center cursor-pointer transition-all');

                    let dot = card.querySelector('span:last-child');
                    if (dot) {
                        if (hasEvents) {
                            dot.className = isActive ? 'w-1.5 h-1.5 rounded-full bg-white mt-1 shrink-0' : 'w-1.5 h-1.5 rounded-full bg-red-600 mt-1 shrink-0';
                        } else {
                            dot.className = 'w-1.5 h-1.5 rounded-full bg-transparent mt-1 shrink-0';
                        }
                    }
                });
            }

            // Update Header
            const monthEl = document.getElementById('mobile-selected-month');
            const dateStrEl = document.getElementById('mobile-selected-date-str');
            try {
                const parts = dateStr.split('-');
                const targetDate = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
                const monthYearStr = targetDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }).toUpperCase();
                const fullDateStr = targetDate.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                if (monthEl) monthEl.textContent = monthYearStr;
                if (dateStrEl) dateStrEl.textContent = fullDateStr;
            } catch (e) {
                if (monthEl) monthEl.textContent = 'SCHEDULE';
                if (dateStrEl) dateStrEl.textContent = dateStr;
            }

            // Filter events for date
            const feedContainer = document.getElementById('mobile-event-feed');
            const emptyState = document.getElementById('mobile-feed-empty');
            const countBadge = document.getElementById('mobile-feed-count');
            if (!feedContainer || !emptyState) return;

            feedContainer.innerHTML = '';
            const dayEvents = [];

            if (window.rawCalendarEvents && window.rawCalendarEvents.length) {
                for (let i = 0; i < window.rawCalendarEvents.length; i++) {
                    const ev = window.rawCalendarEvents[i];
                    if (isEventOnDate(ev, dateStr)) {
                        dayEvents.push(ev);
                    }
                }
            }

            if (countBadge) {
                countBadge.textContent = dayEvents.length + (dayEvents.length === 1 ? ' record' : ' records');
            }

            if (dayEvents.length === 0) {
                feedContainer.classList.add('hidden');
                emptyState.classList.remove('hidden');
                emptyState.classList.add('flex');
            } else {
                emptyState.classList.add('hidden');
                emptyState.classList.remove('flex');
                feedContainer.classList.remove('hidden');

                dayEvents.forEach(ev => {
                    const cardEl = renderMobileEventCard(ev, dateStr);
                    feedContainer.appendChild(cardEl);
                });
            }
        }

        function renderMobileEventCard(ev, dateStr) {
            const props = ev.extendedProps || {};
            const leaveType = (props.leaveType || '').toUpperCase();
            const isAct = Boolean(props.isActivity || leaveType === 'ACTIVITY');
            const isHol = Boolean(props.isHoliday || leaveType === 'HOLIDAY');

            // 1. Employee Name
            let employeeName = '';
            if (isHol) {
                let hName = props.details || ev.title || 'Public Holiday';
                employeeName = hName.replace(/^\[Holiday\]\s*/i, '').trim();
            } else if (props.applicantName && props.applicantName.trim()) {
                employeeName = props.applicantName.trim();
            } else {
                let t = ev.title || 'Employee';
                t = t.replace(/^\[[^\]]+\]\s*/, '').replace(/\s*-[^-]+$/, '').replace(/\s*\([^)]*\)$/, '');
                employeeName = t.trim() || 'Employee';
            }

            // Initials
            const initials = employeeName.split(' ').map(n => n[0]).filter(Boolean).slice(0, 2).join('').toUpperCase() || 'EMP';

            // 2. Type Badge & Color
            let badgeText = '';
            let badgeClass = '';
            let avatarClass = '';
            let borderAccent = '';

            if (isHol) {
                badgeText = 'Public Holiday';
                badgeClass = 'bg-red-100 text-red-800 border-red-300';
                avatarClass = 'bg-red-600 text-white';
                borderAccent = 'border-l-4 border-l-red-600';
            } else if (isAct) {
                badgeText = props.categoryLabel || props.category || 'Activity';
                badgeClass = 'bg-indigo-100 text-indigo-800 border-indigo-300';
                avatarClass = 'bg-indigo-600 text-white';
                borderAccent = 'border-l-4 border-l-indigo-600';
            } else if (leaveType === 'MC') {
                badgeText = 'Medical (MC)';
                badgeClass = 'bg-rose-100 text-rose-800 border-rose-300';
                avatarClass = 'bg-rose-600 text-white';
                borderAccent = 'border-l-4 border-l-rose-600';
            } else if (leaveType === 'EL') {
                badgeText = 'Emergency (EL)';
                badgeClass = 'bg-amber-100 text-amber-800 border-amber-300';
                avatarClass = 'bg-amber-600 text-white';
                borderAccent = 'border-l-4 border-l-amber-600';
            } else if (leaveType === 'OUTSTATION' || leaveType === 'MILEAGE') {
                badgeText = 'Outstation';
                badgeClass = 'bg-sky-100 text-sky-800 border-sky-300';
                avatarClass = 'bg-sky-600 text-white';
                borderAccent = 'border-l-4 border-l-sky-600';
            } else {
                badgeText = props.typeLabel || 'Annual Leave (AL)';
                badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                avatarClass = 'bg-emerald-600 text-white';
                borderAccent = 'border-l-4 border-l-emerald-600';
            }

            // 3. Subtitle / description
            let subInfo = '';
            let subIcon = 'info';
            if (isHol) {
                subInfo = 'National Public Holiday';
                subIcon = 'flag';
            } else if (isAct) {
                let timeStr = props.formattedTime || props.startTime || '';
                let actTitle = props.activityTitle || props.description || ev.title || 'Activity';
                actTitle = actTitle.replace(/^\[[^\]]+\]\s*/, '').trim();
                subInfo = (timeStr && timeStr !== 'All Day' ? timeStr + ' • ' : '') + actTitle;
                subIcon = 'schedule';
            } else if (leaveType === 'OUTSTATION' || leaveType === 'MILEAGE') {
                const dest = (props.details || props.description || '').replace(/^Destination:\s*/i, '').trim();
                subInfo = dest || 'Official Outstation Travel';
                subIcon = 'commute';
            } else {
                const remark = (props.details || props.description || '').trim();
                subInfo = remark || (props.typeLabel || 'Approved Leave');
                subIcon = 'notes';
            }

            const deptText = props.department ? props.department : '';

            const card = document.createElement('div');
            card.className = 'w-full bg-white border border-gray-200 rounded-xl p-3 shadow-xs flex flex-col gap-2 cursor-pointer hover:border-gray-300 transition-colors ' + borderAccent;

            card.innerHTML = 
                '<div class="flex items-start justify-between gap-2.5">' +
                    '<div class="flex items-center gap-2.5 min-w-0">' +
                        '<div class="w-9 h-9 rounded-full flex items-center justify-center font-bold text-xs shrink-0 shadow-xs ' + avatarClass + '">' +
                            escapeHtml(initials) +
                        '</div>' +
                        '<div class="min-w-0 flex-1">' +
                            '<h4 class="font-bold text-sm text-gray-900 leading-tight truncate">' + escapeHtml(employeeName) + '</h4>' +
                            (deptText ? '<p class="text-[11px] text-gray-500 font-medium truncate mt-0.5">' + escapeHtml(deptText) + '</p>' : '') +
                        '</div>' +
                    '</div>' +
                    '<span class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-md border ' + badgeClass + '">' +
                        escapeHtml(badgeText) +
                    '</span>' +
                '</div>' +
                (subInfo ? 
                    '<div class="text-xs text-gray-600 bg-gray-50/80 px-2.5 py-1.5 rounded-lg border border-gray-100 flex items-center gap-1.5 min-w-0">' +
                        '<span class="material-symbols-outlined text-[15px] text-gray-400 shrink-0">' + subIcon + '</span>' +
                        '<span class="truncate font-medium">' + escapeHtml(subInfo) + '</span>' +
                    '</div>' : '');

            card.addEventListener('click', function() {
                currentRosterDate = dateStr;
                openCalendarEventModal(ev, true);
            });

            return card;
        }

        /**
         * Modal 1: Daily Absence & Activity Roster
         * Triggered on entire day cell click.
         */
        function openDayRosterModal(dateStr) {
            if (!dateStr) return;
            currentRosterDate = dateStr;

            const modal = document.getElementById('dayRosterModal');
            const headerDate = document.getElementById('rosterModal-headerDate');
            const listContainer = document.getElementById('rosterModal-content');
            const emptyState = document.getElementById('rosterModal-empty');
            const counter = document.getElementById('rosterModal-counter');

            if (!modal || !listContainer) return;

            headerDate.textContent = formatRosterDateHeader(dateStr);
            listContainer.innerHTML = '';
            emptyState.classList.add('hidden');
            listContainer.classList.remove('hidden');
            if (counter) counter.textContent = 'Loading schedule...';

            modal.classList.remove('hidden');
            modal.classList.add('flex');

            // 1. Gather deduplicated pre-loaded events from window.rawCalendarEvents
            const eventsFromCalendar = [];
            const source = window.rawCalendarEvents || [];

            source.forEach((item) => {
                const props = item.extendedProps || {};
                const leaveType = (props.leaveType || item.leaveType || '').toUpperCase();
                const isHol = Boolean(props.isHoliday || leaveType === 'HOLIDAY');
                if (isHol) return; // Exclude national holidays from staff out-of-office roster

                if (isEventOnDate(item, dateStr)) {
                    eventsFromCalendar.push(item);
                }
            });

            // If preloaded events found, render them immediately
            if (eventsFromCalendar.length > 0) {
                renderRosterItems(eventsFromCalendar, dateStr);
            }

            // 2. Also dispatch AJAX fetch to backend endpoint to ensure complete synchronized data
            fetch('{{ route('calendar.absences') }}?date=' + encodeURIComponent(dateStr))
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(data => {
                    if (Array.isArray(data)) {
                        renderRosterItems(data, dateStr);
                    } else if (eventsFromCalendar.length === 0) {
                        renderRosterItems([], dateStr);
                    }
                })
                .catch(err => {
                    console.warn('[Calendar] AJAX fetch fallback to client events:', err);
                    if (eventsFromCalendar.length === 0) {
                        renderRosterItems([], dateStr);
                    }
                });
        }

        function renderRosterItems(items, dateStr) {
            const listContainer = document.getElementById('rosterModal-content');
            const emptyState = document.getElementById('rosterModal-empty');
            const counter = document.getElementById('rosterModal-counter');
            if (!listContainer) return;

            currentRosterEvents = items.map((ev, idx) => ({ event: ev, index: idx }));
            listContainer.innerHTML = '';

            if (items.length === 0) {
                emptyState.classList.remove('hidden');
                listContainer.classList.add('hidden');
                if (counter) counter.textContent = 'All staff scheduled in-office';
                return;
            }

            emptyState.classList.add('hidden');
            listContainer.classList.remove('hidden');
            if (counter) counter.textContent = items.length + (items.length === 1 ? ' staff member recorded' : ' staff members recorded');

            items.forEach((ev, rIdx) => {
                const props = ev.extendedProps || ev;
                const leaveType = (props.leaveType || props.leave_type || ev.leaveType || '').toUpperCase();
                const isAct = Boolean(props.isActivity || props.is_activity || leaveType === 'ACTIVITY');
                const staffName = props.applicantName || props.applicant_name || props.employeeName || props.employee_name || ev.applicantName || ev.title || 'Staff Member';
                const dept = props.department || props.departmentName || props.department_name || ev.department || 'General';

                // Determine Type Badge
                let badgeText = '';
                let badgeBg = '';
                if (isAct) {
                    const cat = (props.category || 'Meeting').toUpperCase();
                    if (cat === 'TRAINING') {
                        badgeText = 'Training';
                        badgeBg = 'bg-purple-100 text-purple-800 border border-purple-300';
                    } else if (cat === 'OUTSTATION') {
                        badgeText = 'Activity / Outstation';
                        badgeBg = 'bg-sky-100 text-sky-800 border border-sky-300';
                    } else if (cat === 'MEETING') {
                        badgeText = 'Meeting';
                        badgeBg = 'bg-indigo-100 text-indigo-800 border border-indigo-300';
                    } else {
                        badgeText = props.categoryLabel || props.category || 'Activity';
                        badgeBg = 'bg-indigo-100 text-indigo-800 border border-indigo-300';
                    }
                } else if (leaveType === 'MC') {
                    badgeText = 'Medical Leave';
                    badgeBg = 'bg-rose-100 text-rose-800 border border-rose-300';
                } else if (leaveType === 'EL') {
                    badgeText = 'Emergency Leave';
                    badgeBg = 'bg-amber-100 text-amber-800 border border-amber-300';
                } else if (leaveType === 'HL') {
                    badgeText = 'Hospitalization';
                    badgeBg = 'bg-blue-100 text-blue-800 border border-blue-300';
                } else if (leaveType === 'UL') {
                    badgeText = 'Unpaid Leave';
                    badgeBg = 'bg-purple-100 text-purple-800 border border-purple-300';
                } else if (leaveType === 'OUTSTATION' || leaveType === 'MILEAGE') {
                    badgeText = 'Activity / Outstation';
                    badgeBg = 'bg-sky-100 text-sky-800 border border-sky-300';
                } else {
                    badgeText = 'Annual Leave';
                    badgeBg = 'bg-emerald-100 text-emerald-800 border border-emerald-300';
                }

                // Short Summary / Time
                let summaryTime = '';
                if (isAct) {
                    const t = props.formattedTime || props.formatted_time || (props.startTime ? (props.startTime + (props.endTime ? ' - ' + props.endTime : '')) : 'All Day');
                    const title = props.activityTitle || props.activity_title || props.title || props.description || '';
                    summaryTime = t + (title ? ' \u2022 ' + title : '');
                } else {
                    const t = props.formattedTime && props.formattedTime !== 'All Day' ? props.formattedTime : 'Full Day';
                    const desc = props.description || props.details || props.reason || props.remarks || ev.details || '';
                    summaryTime = t + (desc ? ' \u2022 ' + desc : '');
                }

                const row = document.createElement('div');
                row.className = 'p-3 bg-gray-50 hover:bg-white border border-gray-200 hover:border-red-400 rounded-xl transition-all shadow-xs cursor-pointer flex items-center justify-between gap-3 group';
                row.setAttribute('data-roster-idx', rIdx);
                row.onclick = function() {
                    openCalendarEventModal(ev, true);
                };

                row.innerHTML = 
                    '<div class="min-w-0 flex-1">' +
                        '<div class="flex items-center gap-2 mb-1 flex-wrap">' +
                            '<span class="font-bold text-gray-900 text-sm group-hover:text-red-700 transition-colors">' + escapeHtml(staffName) + '</span>' +
                            '<span class="text-xs text-gray-500 font-medium">&bull; ' + escapeHtml(dept) + '</span>' +
                        '</div>' +
                        '<div class="text-xs text-gray-600 truncate">' + escapeHtml(summaryTime) + '</div>' +
                    '</div>' +
                    '<div class="flex items-center gap-2.5 shrink-0">' +
                        '<span class="text-xs font-bold px-2.5 py-1 rounded-full ' + badgeBg + '">' +
                            escapeHtml(badgeText) +
                        '</span>' +
                        '<span class="material-symbols-outlined text-gray-400 group-hover:text-red-700 group-hover:translate-x-0.5 transition-all text-[20px]">chevron_right</span>' +
                    '</div>';
                listContainer.appendChild(row);
            });
        }

        function closeDayRosterModal() {
            const modal = document.getElementById('dayRosterModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        /**
         * Modal 2: Detailed Application Drill-Down
         */
        function openCalendarEventModal(event, fromRoster) {
            closeDayRosterModal();

            const props = event.extendedProps || event;
            const modal = document.getElementById('calendarEventModal');
            if (!modal) return;

            const isAct = Boolean(props.isActivity || event.leaveType === 'ACTIVITY');
            const isHol = Boolean(props.isHoliday || event.leaveType === 'HOLIDAY');
            const leaveType = (props.leaveType || event.leaveType || '').toUpperCase();

            // Badge styling
            const badge = document.getElementById('calModal-badge');
            if (badge) {
                if (isAct) {
                    badge.className = 'px-2 py-0.5 rounded text-xs font-bold bg-indigo-600 text-white';
                    badge.innerText = props.categoryLabel || props.category || 'Activity';
                } else if (isHol) {
                    badge.className = 'px-2 py-0.5 rounded text-xs font-bold bg-red-600 text-white';
                    badge.innerText = 'Holiday';
                } else {
                    badge.className = 'px-2 py-0.5 rounded text-xs font-bold bg-emerald-600 text-white';
                    badge.innerText = props.typeLabel || 'Leave';
                }
            }

            // Category Pill in Body
            const catPill = document.getElementById('calModal-categoryPill');
            if (catPill) {
                if (isAct) {
                    catPill.innerText = props.categoryLabel || props.category || 'Activity';
                    catPill.className = 'text-xs font-bold px-2.5 py-1 rounded-md bg-indigo-100 text-indigo-800 border border-indigo-200';
                } else if (isHol) {
                    catPill.innerText = 'Public Holiday';
                    catPill.className = 'text-xs font-bold px-2.5 py-1 rounded-md bg-red-100 text-red-800 border border-red-200';
                } else {
                    catPill.innerText = props.typeLabel || (leaveType === 'MC' ? 'Medical Leave' : 'Annual Leave');
                    catPill.className = 'text-xs font-bold px-2.5 py-1 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-200';
                }
            }

            // Title
            const titleElem = document.getElementById('calModal-title');
            if (titleElem) {
                if (isAct && props.activityTitle) {
                    titleElem.innerText = props.activityTitle;
                } else {
                    titleElem.innerText = event.title || 'Application Details';
                }
            }

            // Person / Dept
            const personElem = document.getElementById('calModal-person');
            if (personElem) {
                personElem.innerText = props.applicantName || (isHol ? 'Public Holiday' : 'Staff');
            }
            const deptElem = document.getElementById('calModal-department');
            if (deptElem) {
                deptElem.innerText = props.department ? props.department + ' Department' : (isHol ? 'National Holiday' : 'General');
            }

            // Date
            const dateElem = document.getElementById('calModal-date');
            if (dateElem) {
                const range = getInclusiveDateRange(event);
                const sStr = range.startDate || currentRosterDate || 'N/A';
                const eStr = range.endDate;
                if (eStr && eStr !== sStr) {
                    dateElem.innerText = sStr + ' to ' + eStr;
                } else {
                    dateElem.innerText = sStr;
                }
            }

            // Time
            const timeElem = document.getElementById('calModal-time');
            if (timeElem) {
                if (isAct) {
                    if (props.formattedTime && props.formattedTime !== 'All Day') {
                        timeElem.innerText = props.formattedTime;
                    } else if (props.startTime || props.endTime) {
                        timeElem.innerText = (props.startTime || '') + (props.endTime ? ' - ' + props.endTime : '');
                    } else {
                        timeElem.innerText = 'All Day';
                    }
                } else if (isHol) {
                    timeElem.innerText = 'All Day';
                } else {
                    timeElem.innerText = props.typeLabel || 'Full Day';
                }
            }

            // Location & Client
            const locContainer = document.getElementById('calModal-loc-container');
            const locElem = document.getElementById('calModal-location');
            const clientElem = document.getElementById('calModal-client');
            if (locContainer && locElem && clientElem) {
                if (isAct && (props.location || props.clientName)) {
                    locElem.innerText = props.location || '—';
                    clientElem.innerText = props.clientName || '—';
                    locContainer.classList.remove('hidden');
                } else {
                    locContainer.classList.add('hidden');
                }
            }

            // Details
            const detailsElem = document.getElementById('calModal-details');
            if (detailsElem) {
                const desc = props.description || props.details || event.details || '';
                detailsElem.innerText = desc.trim() !== '' ? desc : 'No additional details provided.';
            }

            // Back button visibility
            const backBtn = document.getElementById('calModal-backBtn');
            if (backBtn) {
                if (currentRosterDate) {
                    backBtn.classList.remove('hidden');
                } else {
                    backBtn.classList.add('hidden');
                }
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeCalendarEventModal() {
            const modal = document.getElementById('calendarEventModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        function backToDayRoster() {
            closeCalendarEventModal();
            if (currentRosterDate) {
                openDayRosterModal(currentRosterDate);
            }
        }

        // Close modals on backdrop click / Escape key
        document.addEventListener('click', function(e) {
            const eventModal = document.getElementById('calendarEventModal');
            const rosterModal = document.getElementById('dayRosterModal');
            if (eventModal && e.target === eventModal) {
                closeCalendarEventModal();
            }
            if (rosterModal && e.target === rosterModal) {
                closeDayRosterModal();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeCalendarEventModal();
                closeDayRosterModal();
            }
        });
    </script>
</body>
</html>
