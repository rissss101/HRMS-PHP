{{-- Replaces: hrms-java/HRMS/web/activity/activity.jsp --}}
@extends('layouts.app')

@section('mainClass', 'glosev-content pt-4 pb-12 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6')

@php
    $toastType = $errorMsg ? 'error' : 'success';
    $toast = $errorMsg ?? $successMsg;
    $toastBg = $toastType === 'error'
        ? 'bg-error-container border-outline-variant text-on-error-container'
        : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed';
    $toastIcon = $toastType === 'error' ? 'error' : 'check_circle';
@endphp

@push('head')
    <!-- jsPDF & AutoTable for Personal History PDF Export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
    <script>
        window.PERSONAL_PDF_CONFIG = {{ \Illuminate\Support\Js::from($pdfUser) }};
    </script>
    <script src="{{ asset('assets/js/pdf-utils.js') }}"></script>

    <script>
        function toggleCategoryFields() {
            const cat = document.getElementById('category').value;
            const locationGroup = document.getElementById('locationGroup');
            const clientGroup = document.getElementById('clientGroup');

            if (cat === 'MEETING') {
                locationGroup.classList.remove('hidden');
                document.getElementById('location').setAttribute('required', 'required');
                clientGroup.classList.remove('hidden');
            } else if (cat === 'OUTSTATION') {
                locationGroup.classList.remove('hidden');
                document.getElementById('location').removeAttribute('required');
                clientGroup.classList.remove('hidden');
            } else {
                locationGroup.classList.add('hidden');
                document.getElementById('location').removeAttribute('required');
                clientGroup.classList.add('hidden');
            }
        }
    </script>
@endpush

@section('content')
@if ($toast !== null)
<div id="activityToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border font-semibold max-w-sm w-[calc(100%-2rem)] {{ $toastBg }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $toastIcon }}</span>
    <span class="flex-1">{{ $toast }}</span>
    <button onclick="document.getElementById('activityToast').classList.add('hidden')"
            class="appearance-none ml-auto hover:opacity-60 transition-opacity">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif

        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h2 class="text-display-sm text-on-surface font-bold tracking-tight">Activity Log</h2>
                <p class="text-body-md text-secondary mt-1">Submit meeting minutes, training logs, outstation duties, and support logs.</p>
            </div>
            <div class="text-right text-sm text-secondary bg-surface-container py-1 px-3 rounded-full shadow-sm whitespace-nowrap">
                {{ today()->format('l, j F Y') }}
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- New Submission Form -->
            <div class="lg:col-span-1">
                <div class="bg-surface border border-outline-variant rounded-xl shadow-sm overflow-hidden flex flex-col h-full">
                    <div class="px-5 py-4 border-b border-outline-variant flex items-center gap-2 bg-surface-container-lowest">
                        <span class="material-symbols-outlined text-primary" style="font-variation-settings:'FILL' 1;">assignment_add</span>
                        <h3 class="font-bold text-[15px]">New Activity</h3>
                    </div>

                    <div class="p-5 flex-1 bg-white">
                        <form action="{{ route('activity.store') }}" method="post" enctype="multipart/form-data" class="space-y-4">
                            @csrf

                            <!-- Category -->
                            <div>
                                <label for="category" class="block text-sm font-semibold text-on-surface mb-1">Category <span class="text-error">*</span></label>
                                <select id="category" name="category" required onchange="toggleCategoryFields()"
                                        class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2">
                                    <option value="" disabled selected>Select Category</option>
                                    <option value="MEETING">Meeting</option>
                                    <option value="TRAINING">Training</option>
                                    <option value="OUTSTATION">Outstation Task</option>
                                    <option value="SUPPORT">Support Log</option>
                                </select>
                            </div>

                            <!-- Activity Name / Title -->
                            <div>
                                <label for="activityName" class="block text-sm font-semibold text-on-surface mb-1">Activity Title <span class="text-error">*</span></label>
                                <input type="text" id="activityName" name="activityName" required
                                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2" />
                            </div>

                            <!-- Date -->
                            <div>
                                <label for="activityDate" class="block text-sm font-semibold text-on-surface mb-1">Date <span class="text-error">*</span></label>
                                <input type="date" id="activityDate" name="activityDate" required
                                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2" />
                            </div>

                            <!-- Time Range -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="startTime" class="block text-sm font-semibold text-on-surface mb-1">Start Time</label>
                                    <input type="time" id="startTime" name="startTime"
                                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2" />
                                </div>
                                <div>
                                    <label for="endTime" class="block text-sm font-semibold text-on-surface mb-1">End Time</label>
                                    <input type="time" id="endTime" name="endTime"
                                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2" />
                                </div>
                            </div>

                            <!-- Dynamic Fields -->
                            <div id="locationGroup" class="hidden">
                                <label for="location" class="block text-sm font-semibold text-on-surface mb-1">Location / Venue</label>
                                <input type="text" id="location" name="location"
                                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2" />
                            </div>
                            <div id="clientGroup" class="hidden">
                                <label for="clientName" class="block text-sm font-semibold text-on-surface mb-1">Client Name (Optional)</label>
                                <input type="text" id="clientName" name="clientName"
                                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2" />
                            </div>

                            <!-- Details -->
                            <div>
                                <label for="activityDetails" class="block text-sm font-semibold text-on-surface mb-1">Details / Remarks</label>
                                <textarea id="activityDetails" name="activityDetails" rows="3"
                                          class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary/20 text-sm py-2 resize-none"></textarea>
                            </div>

                            <!-- Attachment -->
                            <div>
                                <label for="attachment" class="block text-sm font-semibold text-on-surface mb-1">Attachment (Optional)</label>
                                <input type="file" id="attachment" name="attachment" accept=".pdf,.doc,.docx,.jpg,.png"
                                       class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-primary file:text-white hover:file:bg-primary-hover cursor-pointer" />
                            </div>

                            <div class="pt-4 mt-4 border-t border-gray-100">
                                <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white py-2 px-4 rounded-md font-semibold text-sm transition-colors shadow-sm flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined text-[18px]">send</span> Submit Report
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Activity History Table -->
            <div class="lg:col-span-2">
                <div class="bg-surface border border-outline-variant rounded-xl shadow-sm overflow-hidden flex flex-col h-full">
                    <div class="px-5 py-4 border-b border-outline-variant flex items-center justify-between gap-2 bg-surface-container-lowest">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-secondary" style="font-variation-settings:'FILL' 1;">history</span>
                            <h3 class="font-bold text-[15px]">My Activity History</h3>
                        </div>
                        <button type="button" class="text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 font-semibold py-1 px-3 rounded inline-flex items-center" onclick="exportPersonalPdf('Activity')">Export to PDF</button>
                    </div>

                    <div class="flex-1 overflow-x-auto bg-white">
                        <table id="personalHistoryTable" class="w-full text-left border-collapse text-sm m-cards">
                            <thead>
                                <tr class="border-b border-outline-variant bg-surface-container-lowest text-secondary font-medium">
                                    <th class="py-3 px-4 w-12 text-center text-[13px] tracking-wide uppercase">ID</th>
                                    <th class="py-3 px-4 text-[13px] tracking-wide uppercase">Category</th>
                                    <th class="py-3 px-4 text-[13px] tracking-wide uppercase" data-m="title">Activity Title</th>
                                    <th class="py-3 px-4 text-[13px] tracking-wide uppercase whitespace-nowrap">Date & Time</th>
                                    <th class="py-3 px-4 text-[13px] tracking-wide uppercase text-center w-24">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($history as $ar)
                                @php
                                    $stat = $ar->status !== null ? strtoupper($ar->status) : 'PENDING';
                                    $badgeClass = match ($stat) {
                                        'APPROVED' => 'bg-green-100 text-green-700 font-semibold',
                                        'REJECTED' => 'bg-red-100 text-red-700 font-semibold',
                                        'EXPIRED' => 'bg-gray-200 text-gray-600 font-bold border border-gray-300 opacity-80',
                                        'PENDING' => 'bg-amber-100 text-amber-700 font-semibold',
                                        default => 'bg-gray-100 text-gray-700',
                                    };
                                @endphp
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="py-3 px-4 text-center font-mono text-gray-500 text-xs">#{{ $ar->id }}</td>
                                    <td class="py-3 px-4">
                                        <span class="font-medium text-gray-800">{{ $ar->categoryLabel() }}</span>
                                        @if ($ar->location !== null && $ar->location !== '')
                                            <div class="text-xs text-gray-500 mt-0.5 truncate max-w-[120px]" title="{{ $ar->location }}">
                                                <span class="material-symbols-outlined text-[11px] align-middle">location_on</span> {{ $ar->location }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-semibold text-gray-900 truncate max-w-[200px]" title="{{ $ar->activity_name ?? '' }}">
                                            {{ $ar->activity_name }}
                                        </div>
                                        @if ($ar->activity_details !== null && $ar->activity_details !== '')
                                            <div class="text-xs text-gray-500 truncate max-w-[200px] mt-0.5" title="{{ $ar->activity_details }}">
                                                {{ $ar->activity_details }}
                                            </div>
                                        @endif
                                        @if ($ar->isAmended())
                                            <span class="inline-flex items-center gap-1 mt-1 text-[10px] font-bold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200" title="Amended by Admin{{ $ar->amended_at ? ' on '.$ar->amended_at->format('Y-m-d H:i:s') : '' }}">
                                                <span class="material-symbols-outlined text-[10px]">edit_note</span> AMENDED
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="whitespace-nowrap font-medium text-gray-800">
                                            {{ $ar->activity_date?->format('d M Y') }}
                                        </div>
                                        <div class="text-xs text-gray-500 mt-0.5 whitespace-nowrap">
                                            @if ($ar->start_time !== null)
                                                {{ $ar->shortTime($ar->start_time) }}@if ($ar->end_time !== null) - {{ $ar->shortTime($ar->end_time) }}@endif
                                            @else
                                                All Day
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <span class="px-2 py-1 rounded text-[11px] uppercase tracking-wider inline-block min-w-[70px] {{ $badgeClass }}">
                                            {{ $stat }}
                                        </span>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="5" class="py-12 text-center text-secondary">
                                        <div class="flex flex-col items-center justify-center">
                                            <span class="material-symbols-outlined text-gray-300 text-5xl mb-2">assignment_ind</span>
                                            <p class="font-medium text-gray-500">No activity reports found</p>
                                        </div>
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
@endsection
