{{-- Replaces: hrms-java/HRMS/web/payroll.jsp --}}
@extends('layouts.app')

@section('mainId', 'payrollMain')

@push('head')
<link rel="stylesheet" href="{{ asset('assets/css/payroll.css') }}" />
@endpush

@section('content')
@php
    $toastMsg = $error ?? $message;
    $isError = $error !== null;
@endphp
@if ($toastMsg !== null)
<div id="payrollToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm rounded-lg shadow-lg border text-body-md font-semibold max-w-sm w-[calc(100%-2rem)] {{ $isError ? 'bg-error-container border-outline-variant text-on-error-container' : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed' }}">
    <span class="material-symbols-outlined text-[20px] shrink-0" style="font-variation-settings:'FILL' 1;">
        {{ $isError ? 'error' : 'check_circle' }}
    </span>
    <span class="flex-1">{{ $toastMsg }}</span>
    <button type="button" onclick="document.getElementById('payrollToast').remove()"
            aria-label="Dismiss notification"
            class="ml-auto hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif
        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-md mb-xl">
            <div>
                <h1 class="font-display-lg text-display-lg text-on-surface tracking-tight leading-tight mb-xs">
                    My Payroll
                </h1>
                <p class="font-body-lg text-body-lg text-secondary">
                    View and download your monthly payslips and annual tax EA forms.
                </p>
            </div>
        </div>

        <!-- ================================================================
             Staff View: 50/50 Split Cards (Logged-in user personal documents)
             ================================================================ -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-lg mb-xl">

            <!-- Left: Monthly Payslips Card -->
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant shadow-sm p-lg flex flex-col">
                <div class="flex justify-between items-center border-b border-gray-200 pb-3 mb-4">
                    <div class="flex items-center gap-xs text-lg font-bold text-gray-900">
                        <span class="material-symbols-outlined text-primary text-[24px]" style="font-variation-settings:'FILL' 1;">payments</span>
                        <h2 class="font-headline-md text-headline-md text-on-surface font-semibold">Monthly Payslips</h2>
                    </div>
                    <select id="yearFilter" name="year" class="form-select text-sm border-gray-300 rounded-md shadow-sm focus:ring-red-500 focus:border-red-500 bg-white" onchange="window.location.href='?year=' + this.value;">
                        <!-- Iterate over available years from the backend -->
                        @foreach ($availableYears as $y)
                            <option value="{{ $y }}" @selected($y === $selectedYear)>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>

                <ul class="flex flex-col gap-sm flex-1">
                    
                        @forelse ($payslips as $doc)
                            <li class="flex items-center justify-between p-sm hover:bg-surface-container-low rounded-xl transition-colors group border border-transparent hover:border-outline-variant">
                                <div class="flex items-center gap-md">
                                    <div class="w-10 h-10 rounded-full bg-primary-fixed flex items-center justify-center text-primary shrink-0">
                                        <span class="material-symbols-outlined text-[20px]" style="font-variation-settings:'FILL' 1;">description</span>
                                    </div>
                                    <div class="flex flex-col">
                                        <span class="font-body-md text-body-md font-semibold text-on-surface">{{ $doc->period_month }} {{ $doc->period_year }}</span>
                                        <span class="font-label-sm text-label-sm text-secondary">
                                            Generated on {{ $doc->uploaded_at?->format('M d, Y') }}
                                        </span>
                                    </div>
                                </div>
                                <a href="{{ url('uploads/'.$doc->file_path) }}"
                                   target="_blank" download
                                   class="p-2 rounded-lg text-primary hover:bg-primary-fixed transition-colors"
                                   title="Download Payslip">
                                    <span class="material-symbols-outlined text-[20px]">download</span>
                                </a>
                            </li>
                        @empty
                        <li class="py-xl text-center text-secondary flex flex-col items-center justify-center gap-xs">
                            <span class="material-symbols-outlined text-4xl text-secondary/40">description</span>
                            <p class="font-body-md text-body-md font-medium">No payslips available yet.</p>
                            <p class="font-label-sm text-label-sm text-secondary">Your monthly payslips will appear here once released by HR.</p>
                        </li>
                    @endforelse
                </ul>
            </div>

            <!-- Right: Annual EA Forms Card -->
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant shadow-sm p-lg flex flex-col">
                <div class="flex items-center justify-between mb-md border-b border-outline-variant pb-sm">
                    <div class="flex items-center gap-xs">
                        <span class="material-symbols-outlined text-tertiary text-[24px]" style="font-variation-settings:'FILL' 1;">folder_special</span>
                        <h2 class="font-headline-md text-headline-md text-on-surface font-semibold">Annual EA Forms</h2>
                    </div>
                    <span class="material-symbols-outlined text-secondary">inventory_2</span>
                </div>

                <ul class="flex flex-col gap-sm flex-1">
                    @forelse ($eaForms as $doc)
                                <li class="flex items-center justify-between p-sm hover:bg-surface-container-low rounded-xl transition-colors group border border-transparent hover:border-outline-variant">
                                    <div class="flex items-center gap-md">
                                        <div class="w-10 h-10 rounded-full bg-tertiary-fixed flex items-center justify-center text-tertiary shrink-0">
                                            <span class="material-symbols-outlined text-[20px]" style="font-variation-settings:'FILL' 1;">inventory_2</span>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="font-body-md text-body-md font-semibold text-on-surface">EA Form {{ $doc->period_year }}</span>
                                            <span class="font-label-sm text-label-sm text-secondary">
                                                Tax Year {{ $doc->period_year }} &bull; Released on {{ $doc->uploaded_at?->format('M d, Y') }}
                                            </span>
                                        </div>
                                    </div>
                                    <a href="{{ url('uploads/'.$doc->file_path) }}"
                                       target="_blank" download
                                       class="p-2 rounded-lg text-primary hover:bg-primary-fixed transition-colors"
                                       title="Download EA Form">
                                        <span class="material-symbols-outlined text-[20px]">download</span>
                                    </a>
                                </li>
                            @empty
                            <li class="py-xl text-center text-secondary flex flex-col items-center justify-center gap-xs">
                                <span class="material-symbols-outlined text-4xl text-secondary/40">folder_off</span>
                                <p class="font-body-md text-body-md font-medium">No EA forms available yet.</p>
                                <p class="font-label-sm text-label-sm text-secondary">Annual tax EA forms will be released by HR annually.</p>
                            </li>
                        @endforelse
                </ul>
            </div>

        </div>
@endsection
