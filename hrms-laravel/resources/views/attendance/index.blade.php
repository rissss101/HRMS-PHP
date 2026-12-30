{{-- Replaces: hrms-java/HRMS/web/attendance/attendance.jsp --}}
@extends('layouts.app')

@php
    $isClockedIn = $todayLog?->clock_in_time !== null;
    $isClockedOut = $todayLog?->clock_out_time !== null;
    $clockInEpochMillis = $isClockedIn ? $todayLog->clock_in_time->getTimestamp() * 1000 : 0;
    // New on request (29 December 2026): each office has its own hours. What the form shows at first (kept after a refusal).
    $formMode = old('workMode', $approvedActivityToday === null ? 'OFFICE' : 'OUTSTATION');
    $formOffice = isset($offices[old('office', 'HQ')]) ? old('office', 'HQ') : 'HQ';
    $formStarts = $offices[$formOffice]['starts'];
    $formStart = $formMode !== 'OFFICE' ? '09:00' : (count($formStarts) === 1 ? $formStarts[0] : (in_array(old('shiftStart'), $formStarts, true) ? old('shiftStart') : null));

    // The shift of today's record once clocked in, otherwise the one of the form.
    $shiftStart = $isClockedIn ? \App\Models\AttendanceLog::shiftStartOf($todayLog->office_shift) : $formStart;
    $lateAfter = $shiftStart === null ? null : \App\Models\AttendanceLog::minutesOfDay($shiftStart) + \App\Services\AttendanceService::GRACE_MINUTES;
    $shiftEnd = $isClockedIn ? \App\Models\AttendanceLog::shiftEndOf($todayLog->office_shift) : ($formStart === null ? null : \App\Models\AttendanceLog::shiftEndOf($formStart));
    $clockText = fn (int $minutes) => sprintf('%02d:%02d %s', (intdiv($minutes, 60) + 11) % 12 + 1, $minutes % 60, $minutes < 720 ? 'AM' : 'PM');

    $isPastGrace = $lateAfter !== null && now()->secondsSinceMidnight() > $lateAfter * 60;
    $isBeforeShiftEnd = $shiftEnd !== null && now()->format('H:i') < $shiftEnd;
@endphp

@push('head')
    <!-- jsPDF & AutoTable for "Export to PDF", as in attendance.jsp (B94) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
    <script>
        window.PERSONAL_PDF_CONFIG = {{ \Illuminate\Support\Js::from($pdfUser) }};
    </script>
    <script src="{{ asset('assets/js/pdf-utils.js') }}"></script>

    <!-- Google Maps Configuration (Mileage Claim Pattern) -->
    <script>
        window.GOOGLE_MAPS_API_KEY = "{{ $googleMapsApiKey }}";
    </script>

    <!-- Task 1: Strict Script Isolation for Live Digital Clock -->
    <script>
    (function() {
        // The late remark box shows once the grace time of the chosen shift (data-late-after, minutes of the day) has passed.
        window.showLateRemark = function() {
            const box = document.getElementById('lateRemarkContainer');
            if (!box) return;
            const now = new Date();
            const secondsToday = now.getHours() * 3600 + now.getMinutes() * 60 + now.getSeconds();
            box.classList.toggle('hidden', box.dataset.lateAfter === '' || secondsToday <= Number(box.dataset.lateAfter) * 60);
        };

        function runLiveClock() {
            try {
                const now = new Date();
                let hours = now.getHours();
                const minutes = String(now.getMinutes()).padStart(2, '0');
                const seconds = String(now.getSeconds()).padStart(2, '0');
                const ampm = hours >= 12 ? 'PM' : 'AM';

                hours = hours % 12;
                hours = hours ? hours : 12;
                const strHours = String(hours).padStart(2, '0');

                const liveTimeEl = document.getElementById('liveTime');
                const liveAmpmEl = document.getElementById('liveAmpm');
                if (liveTimeEl) liveTimeEl.textContent = strHours + ':' + minutes + ':' + seconds;
                if (liveAmpmEl) liveAmpmEl.textContent = ampm;

                window.showLateRemark();
            } catch (err) {
                console.error('[Clock Error]', err);
            }
        }

        try {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function() {
                    runLiveClock();
                    setInterval(runLiveClock, 1000);
                });
            } else {
                runLiveClock();
                setInterval(runLiveClock, 1000);
            }
        } catch (e) {
            console.error('[Clock Init Error]', e);
        }
    })();
    </script>

    <style>
        .work-mode-radio:checked + label {
            background-color: #b7131a;
            color: white;
            border-color: #b7131a;
            box-shadow: 0 1px 3px rgba(183, 19, 26, 0.3);
        }
        .digital-clock {
            font-variant-numeric: tabular-nums;
            letter-spacing: -0.02em;
        }
    </style>
@endpush

@section('mainClass', 'p-3 sm:p-6 max-w-7xl mx-auto space-y-4 sm:space-y-6')

@section('content')

        <!-- ── Toast Notifications ── -->
        @if (trim((string) $successMsg) !== '')
        <div class="flex items-center gap-3 p-4 rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm shadow-sm transition-all" id="toast-success">
            <span class="material-symbols-outlined text-green-600">check_circle</span>
            <span class="font-medium">{{ $successMsg }}</span>
            <button type="button" onclick="document.getElementById('toast-success').remove()" class="ml-auto text-green-600 hover:text-green-800">
                <span class="material-symbols-outlined text-sm">close</span>
            </button>
        </div>
        @endif
        @if (trim((string) $errorMsg) !== '')
        <div class="flex items-center gap-3 p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm shadow-sm transition-all" id="toast-error">
            <span class="material-symbols-outlined text-red-600">error</span>
            <span class="font-medium">{{ $errorMsg }}</span>
            <button type="button" onclick="document.getElementById('toast-error').remove()" class="ml-auto text-red-600 hover:text-red-800">
                <span class="material-symbols-outlined text-sm">close</span>
            </button>
        </div>
        @endif

        <!-- ── Cross-Module Synchronization Banners ── -->
        @if ($approvedLeaveToday)
            <div class="flex items-center gap-3 p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 shadow-sm">
                <span class="material-symbols-outlined text-blue-600 text-2xl">event_available</span>
                <div>
                    <p class="font-bold text-sm">You are on Approved Leave today.</p>
                    <p class="text-xs text-blue-700 mt-0.5">Status: <strong>{{ $approvedLeaveToday }}</strong>. You are not required to clock in unless performing exceptional on-call duties.</p>
                </div>
            </div>
        @endif

        @if ($approvedActivityToday)
            <div class="flex items-center gap-3 p-4 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-900 shadow-sm">
                <span class="material-symbols-outlined text-indigo-600 text-2xl">assignment</span>
                <div>
                    <p class="font-bold text-sm">Scheduled Client Activity / Outstation Assignment</p>
                    <p class="text-xs text-indigo-700 mt-0.5">Linked Activity: <strong>{{ $approvedActivityToday }}</strong>. Outstation work mode has been pre-selected.</p>
                </div>
            </div>
        @endif

        @if ($holidayToday)
            <div class="flex items-center gap-3 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 shadow-sm">
                <span class="material-symbols-outlined text-amber-600 text-2xl">celebration</span>
                <div>
                    <p class="font-bold text-sm">Public Holiday</p>
                    <p class="text-xs text-amber-700 mt-0.5">Today is observed as <strong>{{ $holidayToday }}</strong>.</p>
                </div>
            </div>
        @endif

        <!-- ═══════════════════════════════════════════════════════════════════
             1. INTERACTIVE CLOCK-IN / CLOCK-OUT HERO CARD
        ════════════════════════════════════════════════════════════════════ -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 sm:p-6 lg:p-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-8 items-center">

                <!-- Left Column: Digital Clock & Real-time Live State -->
                <div class="lg:col-span-6 space-y-3 sm:space-y-4">
                    <div class="inline-flex max-w-full items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold
                        @if (! $isClockedIn)
                            bg-gray-100 text-gray-700 border border-gray-200
                        @elseif (! $isClockedOut)
                            @if (strcasecmp($todayLog->statusCode(), 'LATE') === 0)
                                bg-amber-50 text-amber-700 border border-amber-200
                            @else
                                bg-emerald-50 text-emerald-700 border border-emerald-200
                            @endif
                        @else
                            bg-teal-50 text-teal-700 border border-teal-200
                        @endif">
                        <span class="w-2 h-2 rounded-full @if (! $isClockedIn)bg-gray-400 @elseif (! $isClockedOut)bg-emerald-500 animate-pulse@elsebg-teal-500 @endif"></span>
                        @if (! $isClockedIn)
                            Not Clocked In Today
                        @elseif (! $isClockedOut)
                            Clocked In ({{ $todayLog->mode() }}) &bull; {{ $todayLog->statusCode() }}
                        @else
                            Shift Completed ({{ $todayLog->hours() }} hrs)
                        @endif
                    </div>

                    <!-- Digital Time Display -->
                    <div>
                        <div class="text-[2.5rem] leading-none sm:text-5xl lg:text-6xl font-extrabold text-gray-900 tracking-tight digital-clock flex items-baseline gap-2">
                            <span id="liveTime">--:--:--</span>
                            <span id="liveAmpm" class="text-xl sm:text-2xl font-bold text-gray-500">--</span>
                        </div>
                        <p class="text-sm font-medium text-gray-500 mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                            <span class="material-symbols-outlined text-base">calendar_today</span>
                            <span id="liveDate">{{ now()->format('l, j F Y') }}</span>
                            <span class="text-xs text-gray-400 ml-1" id="shiftHours">{{ $shiftStart === null ? '(Shift: choose your shift)' : '(Shift: '.$clockText(\App\Models\AttendanceLog::minutesOfDay($shiftStart)).' – '.$clockText(\App\Models\AttendanceLog::minutesOfDay($shiftEnd)).')' }}</span>
                        </p>
                    </div>

                    <!-- Live Elapsed Counter if Clocked In -->
                    @if ($isClockedIn && ! $isClockedOut)
                    <div class="p-3.5 rounded-xl bg-red-50/60 border border-red-100 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-xl">timelapse</span>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Elapsed Work Time</p>
                            <p class="text-lg font-bold text-gray-900 digital-clock" id="liveElapsed">00h 00m 00s</p>
                        </div>
                        <div class="ml-auto text-right text-xs text-gray-500">
                            <span>Clock In: <strong>{{ $todayLog->clockInText() }}</strong></span>
                        </div>
                    </div>
                    <script>
                    (function() {
                        const clockInEpoch = {{ $clockInEpochMillis }};
                        function runLiveElapsed() {
                            try {
                                if (!clockInEpoch) return;
                                const now = Date.now();
                                let diffSec = Math.floor((now - clockInEpoch) / 1000);
                                if (diffSec < 0) diffSec = 0;

                                const h = Math.floor(diffSec / 3600);
                                const m = Math.floor((diffSec % 3600) / 60);
                                const s = diffSec % 60;

                                const elapsedEl = document.getElementById('liveElapsed');
                                if (elapsedEl) {
                                    elapsedEl.textContent = String(h).padStart(2, '0') + 'h ' +
                                                            String(m).padStart(2, '0') + 'm ' +
                                                            String(s).padStart(2, '0') + 's';
                                }
                            } catch (e) {
                                console.error('[Elapsed Counter Error]', e);
                            }
                        }
                        try {
                            if (document.readyState === 'loading') {
                                document.addEventListener('DOMContentLoaded', function() {
                                    runLiveElapsed();
                                    setInterval(runLiveElapsed, 1000);
                                });
                            } else {
                                runLiveElapsed();
                                setInterval(runLiveElapsed, 1000);
                            }
                        } catch (e) {
                            console.error('[Elapsed Init Error]', e);
                        }
                    })();
                    </script>
                    @elseif ($isClockedOut)
                    <div class="p-3.5 rounded-xl bg-teal-50/60 border border-teal-100 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-teal-100 text-teal-700 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-xl">check_circle</span>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-teal-800 uppercase tracking-wider">Daily Record Completed</p>
                            <p class="text-sm font-bold text-teal-900">
                                {{ $todayLog->clockInText() }} &ndash; {{ $todayLog->clockOutText() }}
                                <span class="font-normal text-xs text-teal-700">({{ $todayLog->hours() }} hrs recorded)</span>
                            </p>
                        </div>
                    </div>
                    @endif
                </div>

                <!-- Right Column: Interactive Actions & Form -->
                <div class="lg:col-span-6 bg-gray-50 rounded-xl p-4 sm:p-5 border border-gray-200">
                    @if (! $isClockedIn)
                    <!-- CLOCK-IN FORM -->
                    <form id="clockInForm" action="{{ route('attendance.clockIn') }}" method="POST" class="space-y-4">
                        @csrf
                        <input type="hidden" name="action" value="clockIn" />
                        <input type="hidden" name="lat" id="clockInLat" value="" />
                        <input type="hidden" name="lng" id="clockInLng" value="" />
                        <input type="hidden" name="location" id="clockInLocation" value="" />
                        <input type="hidden" name="locationName" id="locationNameInput" value="" />

                        <!-- Work Mode Selector -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-2">Select Work Mode</label>
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <input type="radio" name="workMode" value="OFFICE" id="modeOffice" class="hidden work-mode-radio"
                                        {{ $formMode === 'OFFICE' ? 'checked' : '' }} />
                                    <label for="modeOffice" class="flex flex-col items-center justify-center py-2.5 px-3 rounded-xl border border-gray-200 bg-white text-gray-700 text-xs font-semibold cursor-pointer hover:bg-gray-100 transition-all text-center">
                                        <span class="material-symbols-outlined text-lg mb-0.5" aria-hidden="true">domain</span>
                                        Office
                                    </label>
                                </div>
                                <div>
                                    <input type="radio" name="workMode" value="WFH" id="modeWfh" class="hidden work-mode-radio" {{ $formMode === 'WFH' ? 'checked' : '' }} />
                                    <label for="modeWfh" class="flex flex-col items-center justify-center py-2.5 px-3 rounded-xl border border-gray-200 bg-white text-gray-700 text-xs font-semibold cursor-pointer hover:bg-gray-100 transition-all text-center">
                                        <span class="material-symbols-outlined text-lg mb-0.5">home</span>
                                        WFH
                                    </label>
                                </div>
                                <div>
                                    <input type="radio" name="workMode" value="OUTSTATION" id="modeOutstation" class="hidden work-mode-radio"
                                        {{ $formMode === 'OUTSTATION' ? 'checked' : '' }} />
                                    <label for="modeOutstation" class="flex flex-col items-center justify-center py-2.5 px-3 rounded-xl border border-gray-200 bg-white text-gray-700 text-xs font-semibold cursor-pointer hover:bg-gray-100 transition-all text-center">
                                        <span class="material-symbols-outlined text-lg mb-0.5">commute</span>
                                        Outstation
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Office and shift (new on request, 29 December 2026; not in Java) -->
                        <div id="officeChoice" class="{{ $formMode === 'OFFICE' ? '' : 'hidden' }}">
                            <div class="flex gap-2">
                                <div class="flex-1 min-w-0">
                                    <label for="officeSelect" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Office</label>
                                    <select name="office" id="officeSelect" class="w-full text-base sm:text-xs font-semibold rounded-lg border-gray-300 focus:border-primary focus:ring-primary bg-white p-2.5">
                                        @foreach ($offices as $code => $office)
                                        <option value="{{ $code }}" data-starts="{{ implode(',', $office['starts']) }}" {{ $formOffice === $code ? 'selected' : '' }}>{{ $office['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="shiftChoice" class="flex-1 min-w-0 {{ count($formStarts) > 1 ? '' : 'hidden' }}">
                                    <label for="shiftSelect" class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Shift</label>
                                    <select name="shiftStart" id="shiftSelect" class="w-full text-base sm:text-xs font-semibold rounded-lg border-gray-300 focus:border-primary focus:ring-primary bg-white p-2.5">
                                        <option value="">Choose shift</option>
                                        @foreach ($offices['PDN']['starts'] as $start)
                                        <option value="{{ $start }}" {{ old('shiftStart') === $start ? 'selected' : '' }}>{{ \Carbon\Carbon::createFromFormat('H:i', $start)->format('ga') }} – {{ \Carbon\Carbon::createFromFormat('H:i', \App\Models\AttendanceLog::shiftEndOf($start))->format('ga') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <p id="shiftError" role="alert" class="hidden text-xs font-semibold text-red-600 mt-1.5">Choose your shift before clocking in.</p>
                        </div>

                        <!-- Geolocation Status Badge -->
                        <div class="flex items-center justify-between text-xs text-gray-600 bg-white p-2.5 rounded-lg border border-gray-200">
                            <div class="flex items-center gap-1.5 truncate">
                                <span class="material-symbols-outlined text-primary text-base shrink-0" id="geoIcon">my_location</span>
                                <span id="realLocationName" class="location-display-text truncate">Fetching location...</span>
                            </div>
                            <button type="button" onclick="fetchAttendanceLocation()" class="text-primary hover:underline font-semibold shrink-0 ml-2">Retry</button>
                        </div>

                        <!-- Late Arrival Remark Prompt -->
                        <div id="lateRemarkContainer" data-late-after="{{ $lateAfter }}" class="{{ $isPastGrace ? '' : 'hidden' }}">
                            <label class="block text-xs font-semibold text-amber-700 uppercase tracking-wider mb-1 flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">schedule</span>
                                <span>Late Arrival Remark (After <span id="lateAfter">{{ $clockText($lateAfter ?? 555) }}</span>)</span>
                            </label>
                            <input type="text" name="remarks" id="clockInRemarks" placeholder="e.g., Heavy traffic / LRT breakdown / Client morning call"
                                   class="w-full text-base sm:text-xs rounded-lg border-amber-300 focus:border-amber-500 focus:ring-amber-500 bg-amber-50/40 p-2.5" />
                        </div>

                        <!-- Action Button -->
                        <button type="button" id="btnClockIn" onclick="handleClockInSubmit()"
                                class="w-full min-h-[52px] py-3.5 px-4 rounded-xl bg-primary hover:bg-primary-hover text-white font-bold text-sm shadow-md transition-all flex items-center justify-center gap-2 cursor-pointer">
                            <span class="material-symbols-outlined text-xl">fingerprint</span>
                            Clock In Now
                        </button>
                        <p id="locationError" role="alert" class="hidden text-xs font-semibold text-red-600"></p>
                    </form>

                    @elseif (! $isClockedOut)
                    <!-- CLOCK-OUT FORM -->
                    <form id="clockOutForm" action="{{ route('attendance.clockOut') }}" method="POST" class="space-y-4">
                        @csrf
                        <input type="hidden" name="action" value="clockOut" />
                        @if ($todayLog->mode() === 'OFFICE')
                        <input type="hidden" name="lat" id="clockOutLat" value="" />
                        <input type="hidden" name="lng" id="clockOutLng" value="" />
                        @endif

                        <div class="space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">Current Mode:</span>
                                <span class="font-bold text-gray-800">{{ $todayLog->mode() }}{{ $todayLog->shiftLabel() ? ' · '.$todayLog->shiftLabel() : '' }}</span>
                            </div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">Clock In Location:</span>
                                <span class="font-medium text-gray-800 truncate max-w-[200px]" title="{{ $todayLog->location() }}">{{ $todayLog->location() }}</span>
                            </div>
                        </div>

                        @if ($todayLog->mode() === 'OFFICE')
                        <!-- Geolocation Status Badge, as in the clock-in form (new on request, 28 December 2026; not in Java) -->
                        <div class="flex items-center justify-between text-xs text-gray-600 bg-white p-2.5 rounded-lg border border-gray-200">
                            <div class="flex items-center gap-1.5 truncate">
                                <span class="material-symbols-outlined text-primary text-base shrink-0" id="geoIcon">my_location</span>
                                <span id="realLocationName" class="location-display-text truncate">Fetching location...</span>
                            </div>
                            <button type="button" onclick="fetchAttendanceLocation()" class="text-primary hover:underline font-semibold shrink-0 ml-2">Retry</button>
                        </div>
                        <p class="text-[11px] text-gray-500">You clocked in as Office, so you can only clock out at an office location.</p>
                        @endif

                        <!-- Early Departure Remark Prompt -->
                        <div id="earlyRemarkContainer" class="{{ $isBeforeShiftEnd ? '' : 'hidden' }}">
                            <label class="block text-xs font-semibold text-amber-700 uppercase tracking-wider mb-1 flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">info</span>
                                Early Departure Reason (Before {{ $clockText(\App\Models\AttendanceLog::minutesOfDay($shiftEnd ?? '18:00')) }})
                            </label>
                            <input type="text" name="remarks" id="clockOutRemarks" value="{{ old('remarks') }}" placeholder="e.g., Early client visit / Medical appointment"
                                   class="w-full text-base sm:text-xs rounded-lg border-amber-300 focus:border-amber-500 focus:ring-amber-500 bg-amber-50/40 p-2.5" />
                        </div>

                        <button type="submit"
                                class="w-full min-h-[52px] py-3.5 px-4 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-sm shadow-md transition-all flex items-center justify-center gap-2 cursor-pointer">
                            <span class="material-symbols-outlined text-xl">logout</span>
                            Clock Out (End Shift)
                        </button>
                    </form>

                    @else
                    <!-- COMPLETED VIEW -->
                    <div class="text-center py-6 space-y-3">
                        <div class="w-12 h-12 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center mx-auto">
                            <span class="material-symbols-outlined text-2xl">verified</span>
                        </div>
                        <h4 class="text-base font-bold text-gray-900">Today's Shift is Completed!</h4>
                        <p class="text-xs text-gray-500">
                            Total logged: <strong>{{ $todayLog->hours() }} hours</strong>. Great work today!
                        </p>
                    </div>
                    @endif
                </div>

            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════════════════
             2. MONTHLY KPI SUMMARY CARDS (5 CARDS)
        ════════════════════════════════════════════════════════════════════ -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4">
            <!-- Card 1: Days Present -->
            <div class="bg-white rounded-xl border border-gray-200 p-3 sm:p-4 shadow-sm flex items-center gap-2.5 sm:gap-3">
                <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-xl">check_circle</span>
                </div>
                <div>
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Days Present</p>
                    <p class="text-xl font-bold text-gray-900">{{ $kpis['daysPresent'] }}</p>
                </div>
            </div>

            <!-- Card 2: Late Arrivals -->
            <div class="bg-white rounded-xl border border-gray-200 p-3 sm:p-4 shadow-sm flex items-center gap-2.5 sm:gap-3">
                <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-xl">schedule</span>
                </div>
                <div>
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Late Arrivals</p>
                    <p class="text-xl font-bold text-gray-900">{{ $kpis['lateArrivals'] }}</p>
                </div>
            </div>

            <!-- Card 3: Avg Working Hours -->
            <div class="bg-white rounded-xl border border-gray-200 p-3 sm:p-4 shadow-sm flex items-center gap-2.5 sm:gap-3">
                <div class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-xl">timelapse</span>
                </div>
                <div>
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Avg Hours/Day</p>
                    <p class="text-xl font-bold text-gray-900">{{ $kpis['avgHours'] }}h</p>
                </div>
            </div>

            <!-- Card 4: Overtime Hours -->
            <div class="bg-white rounded-xl border border-gray-200 p-3 sm:p-4 shadow-sm flex items-center gap-2.5 sm:gap-3">
                <div class="w-10 h-10 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-xl">more_time</span>
                </div>
                <div>
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Overtime (&gt;9h)</p>
                    <p class="text-xl font-bold text-gray-900">{{ $kpis['overtimeHours'] }}h</p>
                </div>
            </div>

            <!-- Card 5: Missed Punches -->
            <div class="bg-white rounded-xl border border-gray-200 p-3 sm:p-4 shadow-sm flex items-center gap-2.5 sm:gap-3 col-span-2 sm:col-span-1">
                <div class="w-10 h-10 rounded-lg bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-xl">warning</span>
                </div>
                <div>
                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Missed Punches</p>
                    <p class="text-xl font-bold text-gray-900">{{ $kpis['missedPunches'] }}</p>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════════════════
             3. PERSONAL ATTENDANCE HISTORY TABLE
        ════════════════════════════════════════════════════════════════════ -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <!-- Header & Filter Bar -->
            <div class="p-4 sm:p-5 border-b border-gray-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3 sm:gap-4">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Attendance History</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Review personal clock-in records, shift duration, and submit time corrections</p>
                </div>

                <!-- Month/Year Filter Form -->
                <form method="GET" action="{{ route('attendance.index') }}" class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2">
                    <select name="month" class="col-span-1 text-sm sm:text-xs rounded-lg border-gray-300 py-2 sm:py-1.5 px-3 font-medium bg-white focus:ring-primary focus:border-primary">
                        <option value="0"  {{ $filterMonth === 0 ? 'selected' : '' }}>All Months (Recent)</option>
                        <option value="1"  {{ $filterMonth === 1 ? 'selected' : '' }}>January</option>
                        <option value="2"  {{ $filterMonth === 2 ? 'selected' : '' }}>February</option>
                        <option value="3"  {{ $filterMonth === 3 ? 'selected' : '' }}>March</option>
                        <option value="4"  {{ $filterMonth === 4 ? 'selected' : '' }}>April</option>
                        <option value="5"  {{ $filterMonth === 5 ? 'selected' : '' }}>May</option>
                        <option value="6"  {{ $filterMonth === 6 ? 'selected' : '' }}>June</option>
                        <option value="7"  {{ $filterMonth === 7 ? 'selected' : '' }}>July</option>
                        <option value="8"  {{ $filterMonth === 8 ? 'selected' : '' }}>August</option>
                        <option value="9"  {{ $filterMonth === 9 ? 'selected' : '' }}>September</option>
                        <option value="10" {{ $filterMonth === 10 ? 'selected' : '' }}>October</option>
                        <option value="11" {{ $filterMonth === 11 ? 'selected' : '' }}>November</option>
                        <option value="12" {{ $filterMonth === 12 ? 'selected' : '' }}>December</option>
                    </select>

                    <select name="year" class="col-span-1 text-sm sm:text-xs rounded-lg border-gray-300 py-2 sm:py-1.5 px-3 font-medium bg-white focus:ring-primary focus:border-primary">
                        <option value="2025" {{ $filterYear === 2025 ? 'selected' : '' }}>2025</option>
                        <option value="2026" {{ $filterYear === 2026 ? 'selected' : '' }}>2026</option>
                        <option value="2027" {{ $filterYear === 2027 ? 'selected' : '' }}>2027</option>
                    </select>

                    <button type="submit" class="px-3 py-2.5 sm:py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold transition-colors">
                        Filter
                    </button>
                    <button type="button" class="text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 font-semibold py-2 sm:py-1 px-3 rounded inline-flex items-center justify-center" onclick="exportPersonalPdf('Attendance')">Export to PDF</button>
                </form>
            </div>

            <!-- Mobile: one card per record (the wide table below is for tablets and desktops) -->
            <div class="md:hidden divide-y divide-gray-100" id="attendanceCards" data-m-more="15">
                
                    @if ($attendanceHistory->isEmpty())
                        <div class="px-4 py-10 text-center text-gray-400">
                            <span class="material-symbols-outlined text-3xl mb-1 text-gray-300">event_busy</span>
                            <p class="font-medium text-sm">No attendance records found for this period.</p>
                        </div>
                    
                    @else
                        @foreach ($attendanceHistory as $item)
                            <div class="p-4 space-y-3">
                                <!-- Date + status -->
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-gray-900">{{ $item->displayDate() }}</p>
                                        <div class="mt-1">
                                            
                                                @if ($item->mode() === 'WFH')
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200"><span class="material-symbols-outlined text-[13px]" aria-hidden="true">home</span> WFH</span>
                                                
                                                @elseif ($item->mode() === 'OUTSTATION')
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 text-purple-700 border border-purple-200"><span class="material-symbols-outlined text-[13px]" aria-hidden="true">commute</span> Outstation</span>
                                                
                                                @else
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-700 border border-gray-200"><span class="material-symbols-outlined text-[13px]" aria-hidden="true">domain</span> Office</span>
                                                    @if ($item->shiftLabel())<span class="ml-1 text-[11px] font-semibold text-gray-500 shift-label">{{ $item->shiftLabel() }}</span>@endif
                                                
                                            @endif
                                        </div>
                                    </div>
                                    
                                        @if ($item->statusCode() === 'PRESENT')<span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold bg-green-50 text-green-700 border border-green-200">PRESENT</span>
                                        @elseif ($item->statusCode() === 'LATE')<span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">LATE</span>
                                        @elseif ($item->statusCode() === 'ACTIVITY')<span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">ACTIVITY</span>
                                        @elseif ($item->statusCode() === 'ON_LEAVE')<span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">ON LEAVE</span>
                                        @elseif ($item->statusCode() === 'MISSED_PUNCH')<span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-50 text-red-700 border border-red-200">MISSED PUNCH</span>
                                        @else<span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-bold bg-gray-100 text-gray-700 border border-gray-200">{{ $item->statusCode() }}</span>
                                    @endif
                                </div>

                                <!-- Clock in / out / hours -->
                                <div class="grid grid-cols-3 gap-2 text-center">
                                    <div class="rounded-lg bg-gray-50 border border-gray-100 py-2 px-1">
                                        <p class="text-[10px] font-semibold uppercase tracking-wider text-gray-400">Clock In</p>
                                        <p class="text-xs font-bold text-gray-800 mt-0.5">{{ $item->clockInText() }}</p>
                                    </div>
                                    <div class="rounded-lg bg-gray-50 border border-gray-100 py-2 px-1">
                                        <p class="text-[10px] font-semibold uppercase tracking-wider text-gray-400">Clock Out</p>
                                        <p class="text-xs font-bold text-gray-800 mt-0.5">{{ $item->clockOutText() }}</p>
                                    </div>
                                    <div class="rounded-lg {{ $item->overtimeMinutes() > 0 ? 'bg-purple-50 border-purple-100' : 'bg-gray-50 border-gray-100' }} border py-2 px-1">
                                        <p class="text-[10px] font-semibold uppercase tracking-wider text-gray-400">Hours</p>
                                        <p class="text-xs font-bold mt-0.5 {{ $item->overtimeMinutes() > 0 ? 'text-purple-700' : 'text-gray-800' }}">{{ $item->hours() }}</p>
                                    </div>
                                </div>

                                @if ($item->overtimeMinutes() > 0)
                                    <p class="text-xs text-green-700 font-semibold flex items-center gap-1">
                                        <span class="material-symbols-outlined text-[14px]">more_time</span>
                                        Overtime: {{ $item->overtimeText() }}
                                    </p>
                                @endif

                                <!-- Location + remarks -->
                                <div class="space-y-1 text-[11px] text-gray-500">
                                    <p class="flex items-start gap-1.5">
                                        <span class="material-symbols-outlined text-[14px] text-gray-400 shrink-0">location_on</span>
                                        <span class="location-cell break-words min-w-0">{{ $item->location() }}</span>
                                    </p>
                                    @if ((string) $item->remarks !== '')
                                        <p class="flex items-start gap-1.5">
                                            <span class="material-symbols-outlined text-[14px] text-gray-400 shrink-0">notes</span>
                                            <span class="break-words min-w-0">{{ $item->remarks }}</span>
                                        </p>
                                    @endif
                                    @if ($item->isAmended())
                                        <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800 border border-amber-300">
                                            <span class="material-symbols-outlined text-[10px]">edit_note</span> Amended by {{ $item->amendedByName() }}
                                        </span>
                                    @endif
                                </div>

                                <!-- Action -->
                                
                                    @if ($item->statusCode() === 'MISSED_PUNCH' && $item->correction_requested)
                                        <div class="flex items-center justify-center gap-1 px-3 py-2 rounded-lg text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            <span class="material-symbols-outlined text-sm">hourglass_empty</span> Correction Pending
                                        </div>
                                    
                                    @elseif ($item->statusCode() === 'MISSED_PUNCH')
                                        <button type="button"
                                                onclick="openCorrectionModal('{{ $item->id }}', '{{ $item->isoDate() }}', '{{ $item->clockInText() }}', '{{ \App\Models\AttendanceLog::shiftEndOf($item->office_shift) }}')"
                                                class="w-full px-3 py-2.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-semibold text-xs transition-colors flex items-center justify-center gap-1.5">
                                            <span class="material-symbols-outlined text-sm">edit_calendar</span> Request Correction
                                        </button>
                                    
                                @endif
                            </div>
                        @endforeach
                    
                @endif
            </div>

            <!-- Table (tablet / desktop) -->
            <div class="hidden md:block overflow-x-auto">
                <table id="personalHistoryTable" class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase font-semibold">
                        <tr>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Work Mode</th>
                            <th class="px-4 py-3">Clock In</th>
                            <th class="px-4 py-3">Clock Out</th>
                            <th class="px-4 py-3">Total Hours</th>
                            <th class="px-4 py-3">Overtime (OT)</th>
                            <th class="px-4 py-3">Location</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Remarks / Audit</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        
                            @if ($attendanceHistory->isEmpty())
                                <tr>
                                    <td colspan="10" class="px-4 py-12 text-center text-gray-400">
                                        <span class="material-symbols-outlined text-3xl mb-1 text-gray-300">event_busy</span>
                                        <p class="font-medium text-sm">No attendance records found for this period.</p>
                                    </td>
                                </tr>
                            
                            @else
                                @foreach ($attendanceHistory as $item)
                                    <tr class="hover:bg-gray-50/70 transition-colors" data-ot="{{ $item->overtimeText() }}">
                                        <!-- Date -->
                                        <td class="px-4 py-3 font-semibold text-gray-900 whitespace-nowrap">
                                            {{ $item->displayDate() }}
                                        </td>

                                        <!-- Work Mode -->
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            
                                                @if ($item->mode() === 'WFH')
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">home</span> WFH
                                                    </span>
                                                
                                                @elseif ($item->mode() === 'OUTSTATION')
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">commute</span> Outstation
                                                    </span>
                                                
                                                @else
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-700 border border-gray-200">
                                                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">domain</span> Office
                                                    </span>
                                                    @if ($item->shiftLabel())<div class="text-[10px] font-semibold text-gray-500 mt-0.5 shift-label">{{ $item->shiftLabel() }}</div>@endif
                                                
                                            @endif
                                        </td>

                                        <!-- Clock In -->
                                        <td class="px-4 py-3 text-gray-700 font-medium whitespace-nowrap">
                                            {{ $item->clockInText() }}
                                        </td>

                                        <!-- Clock Out -->
                                        <td class="px-4 py-3 text-gray-700 font-medium whitespace-nowrap">
                                            {{ $item->clockOutText() }}
                                        </td>

                                        <!-- Total Hours -->
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="font-bold {{ $item->overtimeMinutes() > 0 ? 'text-purple-700' : 'text-gray-900' }}">
                                                {{ $item->hours() }} hrs
                                            </span>
                                            @if ($item->overtimeMinutes() > 0)
                                                <span class="text-[10px] text-purple-600 bg-purple-50 px-1.5 py-0.2 rounded font-medium ml-1">OT</span>
                                            @endif
                                        </td>

                                        <!-- Overtime (OT) -->
                                        <td class="px-4 py-3 whitespace-nowrap" data-ot="{{ $item->overtimeText() }}">
                                            <span class="{{ $item->overtimeMinutes() > 0 ? 'text-green-600 font-bold' : 'text-gray-500' }}">
                                                {{ $item->overtimeText() }}
                                            </span>
                                        </td>

                                        <!-- Geolocation / Location -->
                                        <td class="px-4 py-3 text-gray-500 text-[11px] max-w-[160px] truncate location-cell" title="{{ $item->location() }}">
                                            {{ $item->location() }}
                                        </td>

                                        <!-- Status Pill -->
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            
                                                @if ($item->statusCode() === 'PRESENT')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-green-50 text-green-700 border border-green-200">
                                                        PRESENT
                                                    </span>
                                                
                                                @elseif ($item->statusCode() === 'LATE')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                        LATE
                                                    </span>
                                                
                                                @elseif ($item->statusCode() === 'ACTIVITY')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                        ACTIVITY
                                                    </span>
                                                
                                                @elseif ($item->statusCode() === 'ON_LEAVE')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                                        ON LEAVE
                                                    </span>
                                                
                                                @elseif ($item->statusCode() === 'MISSED_PUNCH')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-50 text-red-700 border border-red-200">
                                                        MISSED PUNCH
                                                    </span>
                                                
                                                @else
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-gray-100 text-gray-700 border border-gray-200">
                                                        {{ $item->statusCode() }}
                                                    </span>
                                                
                                            @endif
                                        </td>

                                        <!-- Remarks / Audit Trail -->
                                        <td class="px-4 py-3 text-gray-600 text-[11px] max-w-[200px]">
                                            <div class="truncate" title="{{ $item->remarks }}">{{ $item->remarks ?? '—' }}</div>
                                            @if ($item->isAmended())
                                                <div class="mt-0.5">
                                                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded text-[10px] font-semibold bg-amber-100 text-amber-800 border border-amber-300"
                                                          title="Amended by {{ $item->amendedByName() }}: {{ $item->amendment_reason }}">
                                                        <span class="material-symbols-outlined text-[10px]">edit_note</span> Amended
                                                    </span>
                                                </div>
                                            @endif
                                        </td>

                                        <!-- Actions -->
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            
                                                @if ($item->statusCode() === 'MISSED_PUNCH' && $item->correction_requested)
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                        <span class="material-symbols-outlined text-xs">hourglass_empty</span> Correction Pending
                                                    </span>
                                                
                                                @elseif ($item->statusCode() === 'MISSED_PUNCH')
                                                    <button type="button"
                                                            onclick="openCorrectionModal('{{ $item->id }}', '{{ $item->isoDate() }}', '{{ $item->clockInText() }}', '{{ \App\Models\AttendanceLog::shiftEndOf($item->office_shift) }}')"
                                                            class="px-2.5 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-semibold text-[11px] transition-colors flex items-center gap-1 ml-auto">
                                                        <span class="material-symbols-outlined text-xs">edit_calendar</span> Request Correction
                                                    </button>
                                                
                                                @else
                                                    <span class="text-gray-300">&mdash;</span>
                                                
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

    @endsection

@push('scripts')
<!-- ═══════════════════════════════════════════════════════════════════
     4. TIME CORRECTION REQUEST MODAL
════════════════════════════════════════════════════════════════════ -->
<div id="correctionModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl border border-gray-200 shadow-xl max-w-md w-full p-4 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-xl">pending_actions</span>
                <h3 class="text-base font-bold text-gray-900">Request Time Regularization</h3>
            </div>
            <button type="button" onclick="closeCorrectionModal()" class="text-gray-400 hover:text-gray-600">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <form action="{{ route('attendance.requestCorrection') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="action" value="requestCorrection" />
            <input type="hidden" name="logId" id="modalLogId" value="" />
            <input type="hidden" name="logDate" id="modalLogDate" value="" />

            <div class="grid grid-cols-2 gap-3 bg-gray-50 p-3 rounded-xl border border-gray-100 text-xs">
                <div>
                    <span class="text-gray-400">Date:</span>
                    <p class="font-bold text-gray-800" id="modalDisplayDate">—</p>
                </div>
                <div>
                    <span class="text-gray-400">Clock In Time:</span>
                    <p class="font-bold text-gray-800" id="modalDisplayClockIn">—</p>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Proposed Clock Out Time <span class="text-red-500">*</span>
                </label>
                <input type="time" name="proposedClockOut" id="modalProposedTime" required
                       class="w-full text-base sm:text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2.5" />
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Reason for Missed Punch / Regularization <span class="text-red-500">*</span>
                </label>
                <textarea name="correctionReason" rows="3" required placeholder="e.g., Forgot to clock out after external vendor meeting"
                          class="w-full text-base sm:text-xs rounded-lg border-gray-300 focus:border-primary focus:ring-primary p-2.5"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeCorrectionModal()" class="px-4 py-2 rounded-lg text-xs font-semibold text-gray-600 hover:bg-gray-100">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-primary hover:bg-primary-hover text-white text-xs font-bold shadow-sm">
                    Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     5. JAVASCRIPT: GEOLOCATION, MODALS & GOOGLE MAPS INTEGRATION
════════════════════════════════════════════════════════════════════ -->
<script>
    // ── Task 3: Bulletproof Geolocation & Reverse Geocoding ──
    // done (optional) runs once: when the position is known, or with the browser's error when it could not be read.
    function fetchAttendanceLocation(done) {
        let called = false;
        const finished = function(error) {
            if (called || typeof done !== 'function') return;
            called = true;
            done(error);
        };
        const displaySpan = document.querySelector('.location-display-text') || document.getElementById('realLocationName') || document.getElementById('locationDisplay');
        if (displaySpan) displaySpan.innerText = "Fetching location...";

        ['clockInLat', 'clockInLng', 'clockOutLat', 'clockOutLng'].forEach(function(id) {
            const input = document.getElementById(id);
            if (input) input.value = '';
        });

        if (!navigator.geolocation) {
            updateLocationUI("Location Access Required");
            finished();
            return;
        }

        navigator.geolocation.getCurrentPosition(
            function(position) {
                const lat = position.coords.latitude;
                const lng = position.coords.longitude;

                const latInput = document.getElementById('clockInLat') || document.getElementById('clockOutLat');
                const lngInput = document.getElementById('clockInLng') || document.getElementById('clockOutLng');
                if (latInput) latInput.value = Number(lat).toFixed(7);
                if (lngInput) lngInput.value = Number(lng).toFixed(7);

                // The address is looked up after the position and is saved with the record; wait 3 seconds for it at most.
                setTimeout(finished, 3000);

                try {
                    if (typeof google !== 'undefined' && google.maps && google.maps.Geocoder) {
                        const geocoder = new google.maps.Geocoder();
                        const latlng = { lat: parseFloat(lat), lng: parseFloat(lng) };

                        geocoder.geocode({ location: latlng }, function(results, status) {
                            if (status === "OK" && results && results.length > 0) {
                                updateLocationUI(results[0].formatted_address);
                            } else {
                                updateLocationUI("Unknown Area (GPS Verified)");
                            }
                            finished();
                        });
                    } else {
                        updateLocationUI("Location Verified (Maps API Offline)");
                        finished();
                    }
                } catch (error) {
                    console.error("Geocoding failed safely:", error);
                    updateLocationUI("Location Verified (Maps API Offline)");
                    finished();
                }
            },
            function(error) {
                console.error("Geolocation permission denied or failed:", error);
                // An earlier read that fails late must not overwrite a position that was found since.
                const latInput = document.getElementById('clockInLat') || document.getElementById('clockOutLat');
                if (!latInput || !latInput.value) updateLocationUI("Location Access Required");
                finished(error);
            },
            // A phone indoors can need more than 10 seconds. A position read in the last 30 seconds is reused.
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 30000 }
        );
    }

    function sanitizeLocationText(locationText) {
        if (!locationText) return locationText;
        if (/apartment/i.test(locationText)) {
            return "Office";
        }
        return locationText.replace(/apartment/gi, "Office");
    }

    function updateLocationUI(locationString) {
        locationString = sanitizeLocationText(locationString);
        const displaySpan = document.querySelector('.location-display-text') || document.getElementById('realLocationName') || document.getElementById('locationDisplay');
        const hiddenInput = document.getElementById('locationNameInput') || document.getElementById('locationName');
        const legacyLoc = document.getElementById('clockInLocation');
        const iconEl = document.getElementById('geoIcon');

        if (displaySpan) displaySpan.innerText = locationString;
        if (hiddenInput) hiddenInput.value = locationString;
        if (legacyLoc) legacyLoc.value = locationString;
        if (iconEl) {
            if (locationString && locationString.includes('Required')) {
                iconEl.className = "material-symbols-outlined text-amber-500 text-base shrink-0";
            } else {
                iconEl.className = "material-symbols-outlined text-green-600 text-base shrink-0";
            }
        }
    }

    function sanitizeAttendanceLocationCells() {
        document.querySelectorAll('.location-cell').forEach(function(cell) {
            const raw = (cell.textContent || '').trim();
            if (/apartment/i.test(raw)) {
                cell.textContent = "Office";
                cell.setAttribute('title', 'Office');
            }
        });
    }

    // Expose globally
    window.fetchAttendanceLocation = fetchAttendanceLocation;
    window.detectLocation = fetchAttendanceLocation;
    window.updateLocationUI = updateLocationUI;
    window.sanitizeLocationText = sanitizeLocationText;

    // Trigger on DOMContentLoaded
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            sanitizeAttendanceLocationCells();
            fetchAttendanceLocation();
        });
    } else {
        sanitizeAttendanceLocationCells();
        fetchAttendanceLocation();
    }

    // Office and shift (new on request, 29 December 2026): the hours under the date and the late remark follow the choice.
    (function() {
        const office = document.getElementById('officeSelect');
        if (!office) return;
        const shift = document.getElementById('shiftSelect');
        const pad = function(n) { return String(n).padStart(2, '0'); };
        const clock = function(m) { return pad((Math.floor(m / 60) + 11) % 12 + 1) + ':' + pad(m % 60) + ' ' + (m < 720 ? 'AM' : 'PM'); };

        function update() {
            const inOffice = document.getElementById('modeOffice').checked;
            const starts = office.options[office.selectedIndex].dataset.starts.split(',');
            document.getElementById('officeChoice').classList.toggle('hidden', !inOffice);
            document.getElementById('shiftChoice').classList.toggle('hidden', starts.length === 1);
            document.getElementById('shiftError').classList.add('hidden');

            const start = !inOffice ? '09:00' : (starts.length === 1 ? starts[0] : shift.value);
            const minutes = start ? Number(start.slice(0, 2)) * 60 + Number(start.slice(3)) : null;
            document.getElementById('shiftHours').textContent = minutes === null
                ? '(Shift: choose your shift)' : '(Shift: ' + clock(minutes) + ' – ' + clock(minutes + {{ \App\Models\AttendanceLog::SHIFT_HOURS * 60 }}) + ')';
            document.getElementById('lateRemarkContainer').dataset.lateAfter = minutes === null ? '' : minutes + {{ \App\Services\AttendanceService::GRACE_MINUTES }};
            if (minutes !== null) document.getElementById('lateAfter').textContent = clock(minutes + {{ \App\Services\AttendanceService::GRACE_MINUTES }});
            window.showLateRemark();
        }

        document.querySelectorAll('input[name="workMode"]').forEach(function(radio) { radio.addEventListener('change', update); });
        office.addEventListener('change', update);
        shift.addEventListener('change', update);
        update();
    })();

    // Changed on request (29 December 2026; Java sends at once): the form is sent only once the position is known, so a
    // press before the phone has found it no longer arrives empty.
    function handleClockInSubmit() {
        const btn = document.getElementById('btnClockIn');
        if (btn.disabled) return;

        // PDN has two shifts: nothing is sent until one is chosen.
        const needsShift = document.getElementById('modeOffice').checked
            && !document.getElementById('shiftChoice').classList.contains('hidden') && !document.getElementById('shiftSelect').value;
        if (needsShift) {
            document.getElementById('shiftError').classList.remove('hidden');
            return;
        }
        const notice = document.getElementById('locationError');
        const label = btn.innerHTML;
        notice.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Checking your location...';

        fetchAttendanceLocation(function(error) {
            if (document.getElementById('clockInLat').value && document.getElementById('clockInLng').value) {
                document.getElementById('clockInForm').submit();
                return;
            }
            btn.disabled = false;
            btn.innerHTML = label;
            notice.textContent = error && error.code === 1
                ? 'Location not detected: allow location access and try again to clock in.'
                : 'Location not detected: your phone could not find its position. Move near a window and try again to clock in.';
            notice.classList.remove('hidden');
        });
    }

    // Enter in the remark box (the phone keyboard's "Go") would send the form by itself: it goes the same way as the button.
    (function() {
        const form = document.getElementById('clockInForm');
        if (!form) return;
        form.addEventListener('submit', function(event) {
            event.preventDefault();
            handleClockInSubmit();
        });
    })();

    // Office clock-out: the page may have been open since the morning, so the position is read again when the button is pressed.
    (function() {
        const form = document.getElementById('clockOutForm');
        if (!form || !document.getElementById('clockOutLat')) return;

        form.addEventListener('submit', function(event) {
            event.preventDefault();
            const btn = form.querySelector('button[type="submit"]');
            if (btn.disabled) return;
            btn.disabled = true;
            btn.textContent = 'Checking your location...';
            fetchAttendanceLocation(function() { form.submit(); });
        });
    })();

    // ── Correction Modal Controls ──
    function openCorrectionModal(id, dateStr, clockInStr, shiftEnd) {
        const modalId = document.getElementById('modalLogId');
        const modalDate = document.getElementById('modalLogDate');
        const displayDate = document.getElementById('modalDisplayDate');
        const displayClockIn = document.getElementById('modalDisplayClockIn');
        const proposedTime = document.getElementById('modalProposedTime');

        if (modalId) modalId.value = id;
        if (modalDate) modalDate.value = dateStr;
        if (displayDate) displayDate.textContent = dateStr;
        if (displayClockIn) displayClockIn.textContent = clockInStr;
        if (proposedTime) proposedTime.value = shiftEnd || "18:00";

        const modal = document.getElementById('correctionModal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }

    function closeCorrectionModal() {
        const modal = document.getElementById('correctionModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }
</script>

<!-- Google Maps Platform: Maps JavaScript API with Places Library (Mileage Claim Pattern) -->
<script async defer src="https://maps.googleapis.com/maps/api/js?key={{ $googleMapsApiKey }}&libraries=places"></script>

@endpush
