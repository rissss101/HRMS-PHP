{{-- Replaces: hrms-java/HRMS/web/profile.jsp --}}
@extends('layouts.app')

@php
    $errorText = $errorMsg === 'InvalidBankAccountFormat'
        ? 'Invalid format: Account number must contain only numbers (10-16 digits).'
        : $errorMsg;
    $toastMsg = $errorText ?? $successMsg;
    $toastBg = $errorText !== null
        ? 'bg-error-container border-outline-variant text-on-error-container'
        : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed';
    $toastIcon = $errorText !== null ? 'error' : 'check_circle';
    $avatarInitial = (string) $profileUser->full_name !== '' ? mb_strtoupper(mb_substr($profileUser->full_name, 0, 1)) : '?';
    $maskVal = function (?string $value): string {
        $text = trim((string) $value);

        return $text === '' ? '—' : (mb_strlen($text) <= 4 ? $text : '••••'.mb_substr($text, -4));
    };
@endphp
@push('head')
    <meta name="description" content="View and manage your Glosev HRMS employee profile, statutory details, and company hardware." />
    <style>
        select.glosev-input, select.appearance-none {
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            appearance: none !important;
            background-image: none !important;
        }
    </style>
@endpush

@section('content')
<!-- Toast Notification -->
@if ($toastMsg !== null)
<div id="profileToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border text-body-md font-semibold
            max-w-sm w-[calc(100%-2rem)] {{ $toastBg }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $toastIcon }}</span>
    <span class="flex-1">{{ $toastMsg }}</span>
    <button onclick="document.getElementById('profileToast').classList.add('toast-hidden')"
            aria-label="Dismiss"
            class="appearance-none ml-auto hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif


        @include('partials.notification-cards')

        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-md mb-xl">
            <div>
                <h1 class="font-display-lg text-display-lg text-on-surface tracking-tight leading-tight mb-xs">My Profile</h1>
                <p class="font-body-lg text-body-lg text-secondary">View your employee record, statutory information, and assigned company assets.</p>
            </div>
            <div class="flex items-center gap-xs font-label-sm text-label-sm text-secondary bg-surface-container-lowest px-sm py-xs rounded-lg border border-outline-variant shadow-soft self-start">
                <span class="font-semibold text-primary">Staff ID:</span>
                <span class="font-bold text-on-surface">#{{ $profileUser->id }}</span>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-lg">

            <!-- ── Left Column: Identity & Contact Card ─────────────────────── -->
            <div class="lg:col-span-1 flex flex-col gap-lg">

                <!-- Avatar Card -->
                <div class="widget-card">
                    <div class="widget-body flex flex-col items-center text-center gap-md">
                        <div class="w-24 h-24 rounded-full bg-primary flex items-center justify-center shrink-0 shadow-lg">
                            <span class="text-on-primary font-bold text-[40px]">{{ $avatarInitial }}</span>
                        </div>
                        <div>
                            <p class="font-headline-md text-headline-md text-on-surface font-bold">{{ $profileUser->full_name }}</p>
                            <p class="font-body-md text-body-md text-secondary mt-xs">{{ $profileUser->email }}</p>
                            <div class="flex items-center justify-center gap-xs mt-sm">
                                <span class="role-badge {{ strcasecmp($userRole, 'Supervisor') === 0 ? 'supervisor' : (strcasecmp($userRole, 'HR') === 0 ? 'hr' : 'staff') }}">
                                    {{ $profileUser->roleName() ?? $userRole }}
                                </span>
                            </div>
                        </div>
                        <div class="w-full border-t border-outline-variant pt-md flex flex-col gap-xs text-body-md text-left">
                            <div class="flex items-center gap-sm text-secondary">
                                <span class="material-symbols-outlined text-[18px] shrink-0">badge</span>
                                <span class="font-semibold text-on-surface">Staff ID</span>
                                <span class="ml-auto">#{{ $profileUser->id }}</span>
                            </div>
                            <div class="flex items-center gap-sm text-secondary">
                                <span class="material-symbols-outlined text-[18px] shrink-0">corporate_fare</span>
                                <span class="font-semibold text-on-surface">Department</span>
                                <span class="ml-auto">{{ $profileUser->department?->name ?? '—' }}</span>
                            </div>
                            <div class="flex items-center gap-sm text-secondary">
                                <span class="material-symbols-outlined text-[18px] shrink-0">work</span>
                                <span class="font-semibold text-on-surface">Type</span>
                                <span class="ml-auto">{{ $profileUser->employment_type ?? '—' }}</span>
                            </div>
                            <div class="flex items-center gap-sm text-secondary">
                                <span class="material-symbols-outlined text-[18px] shrink-0">calendar_today</span>
                                <span class="font-semibold text-on-surface">Hire Date</span>
                                <span class="ml-auto">{{ $profileUser->hire_date ?? '—' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Contact Info Card -->
                <div class="widget-card">
                    <div class="widget-header flex justify-between items-center">
                        <div class="flex items-center gap-xs">
                            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">contacts</span>
                            <h2 class="font-headline-md text-headline-md text-on-surface">Contact Info</h2>
                        </div>
                        <button type="button" onclick="openEditContactModal()" class="text-xs text-primary hover:underline font-semibold flex items-center gap-1">
                            <span class="material-symbols-outlined text-[14px]">edit</span> Edit
                        </button>
                    </div>
                    <div class="widget-body flex flex-col gap-sm">
                        <div class="flex flex-col gap-[2px]">
                            <p class="font-label-sm text-label-sm text-secondary uppercase">Phone</p>
                            <p class="font-body-md text-body-md text-on-surface">{{ $profileUser->phone_number ?? '—' }}</p>
                        </div>
                        <div class="flex flex-col gap-[2px]">
                            <p class="font-label-sm text-label-sm text-secondary uppercase">Address</p>
                            <p class="font-body-md text-body-md text-on-surface">{{ $profileUser->address ?? '—' }}</p>
                        </div>
                        <div class="border-t border-outline-variant pt-sm mt-sm">
                            <p class="font-label-sm text-label-sm text-secondary uppercase mb-xs">Emergency Contact</p>
                            <p class="font-body-md text-body-md text-on-surface font-semibold">{{ $profileUser->emergency_contact_name ?? '—' }}</p>
                            <p class="font-body-sm text-body-sm text-secondary mt-0.5">
                                <span class="font-medium text-gray-700">{{ $profileUser->emergency_contact_relation ?? 'Contact' }}</span>
                                @if ((string) $profileUser->emergency_contact_phone !== '')
                                    &bull; {{ $profileUser->emergency_contact_phone }}
                                @endif
                            </p>
                        </div>
                    </div>
                </div>

                {{-- New on request (2026-12-29): the staff user manual. Hidden when the file is not on the server. --}}
                @if ($userManual)
                <div class="widget-card" id="userManualCard">
                    <div class="widget-header flex justify-between items-center">
                        <div class="flex items-center gap-xs">
                            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">menu_book</span>
                            <h2 class="font-headline-md text-headline-md text-on-surface">User Manual</h2>
                        </div>
                    </div>
                    <div class="widget-body flex flex-col gap-md">
                        <div class="flex items-start gap-sm">
                            <div class="w-10 h-12 rounded-md bg-red-50 border border-red-200 flex items-center justify-center shrink-0">
                                <span class="text-[10px] font-bold text-red-700 tracking-wide">PDF</span>
                            </div>
                            <div class="min-w-0">
                                <p class="font-body-md text-body-md text-on-surface font-semibold">Glosev HRMS User Manual</p>
                                <p class="font-body-sm text-body-sm text-secondary mt-0.5">Step-by-step help for every page of the system. PDF, {{ $userManual['size'] }}.</p>
                            </div>
                        </div>
                        <div class="flex gap-sm">
                            <a href="{{ $userManual['url'] }}" target="_blank" rel="noopener"
                               class="flex-1 inline-flex items-center justify-center gap-xs h-10 rounded-md bg-primary text-on-primary text-sm font-semibold hover:bg-primary-container transition-colors">
                                <span class="material-symbols-outlined text-[18px]">open_in_new</span> Open
                            </a>
                            <a href="{{ $userManual['url'] }}" download="Glosev HRMS User Manual.pdf"
                               class="flex-1 inline-flex items-center justify-center gap-xs h-10 rounded-md border border-outline-variant bg-surface-container-lowest text-on-surface text-sm font-semibold hover:bg-surface-container transition-colors">
                                <span class="material-symbols-outlined text-[18px]">download</span> Download
                            </a>
                        </div>
                    </div>
                </div>
                @endif

            </div>

            <!-- ── Right Column: Banking & Statutory Info ───────────────────── -->
            <div class="lg:col-span-2 flex flex-col gap-lg">

                <!-- Banking Details Card -->
                <div class="widget-card">
                    <div class="widget-header flex items-center justify-between">
                        <div class="flex items-center gap-xs flex-wrap">
                            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">account_balance</span>
                            <h2 class="font-headline-md text-headline-md text-on-surface">Banking Details</h2>
                            @if ($pendingBankRequest)
                                <span class="bg-yellow-100 text-yellow-800 border border-yellow-300 text-xs px-2 py-1 rounded font-semibold flex items-center gap-1 shadow-2xs">
                                    <span class="material-symbols-outlined text-[14px] text-yellow-700">hourglass_top</span>
                                    Amendment Pending Super Admin Approval
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($pendingBankRequest)
                                <button type="button" disabled
                                        class="bg-gray-200 text-gray-500 font-bold py-1 px-3 rounded text-sm flex items-center gap-1 cursor-not-allowed opacity-75 shadow-none"
                                        title="An amendment request is already pending Super Admin approval">
                                    <span class="material-symbols-outlined text-[15px]">lock</span>
                                    Update Bank Details
                                </button>
                            @else
                                <button type="button" onclick="openUpdateBankModal()"
                                        class="bg-red-600 hover:bg-red-700 text-white font-bold py-1 px-3 rounded text-sm transition-colors flex items-center gap-1 cursor-pointer shadow-sm">
                                    <span class="material-symbols-outlined text-[15px]">edit_document</span>
                                    Update Bank Details
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="widget-body">
                        @if ($pendingBankRequest)
                            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-3 text-xs flex items-center gap-2.5 mb-4">
                                <span class="material-symbols-outlined text-amber-600 text-[20px] shrink-0">pending_actions</span>
                                <div>
                                    <p class="font-bold">Banking Details Amendment Pending Super Admin Approval</p>
                                    <p class="text-[11px] text-amber-700 mt-0.5">
                                        Submitted on {{ $pendingBankRequest->created_at?->format('Y-m-d H:i:s.0') }} &bull;
                                        Requested Bank: <strong>{{ $pendingBankRequest->bank_name }}</strong> &bull;
                                        Requested Account: <strong>{{ $maskVal($pendingBankRequest->account_number) }}</strong>
                                    </p>
                                </div>
                                <form action="{{ route('profile.bank.cancel') }}" method="POST" class="ml-auto shrink-0">
                                    @csrf
                                    <button type="submit" onclick="return confirm('Cancel this pending request? You can then submit a new one.');"
                                            class="px-3 py-1.5 bg-white text-red-700 border border-red-200 text-xs font-bold rounded-lg hover:bg-red-50 transition-colors">
                                        Cancel Request
                                    </button>
                                </form>
                            </div>
                        @endif
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-md">
                            <div class="flex flex-col gap-[2px]">
                                <p class="font-label-sm text-label-sm text-secondary uppercase">Bank Name</p>
                                <p class="font-body-md text-body-md text-on-surface font-semibold">{{ $profileUser->bank_name ?? '—' }}</p>
                            </div>
                            <div class="flex flex-col gap-[2px]">
                                <p class="font-label-sm text-label-sm text-secondary uppercase">Account Number</p>
                                <div class="flex items-center">
                                    <span class="font-body-md text-body-md text-on-surface font-semibold font-mono"
                                          data-state="masked"
                                          data-raw="{{ trim((string) $profileUser->account_number) }}">
                                        {{ $maskVal($profileUser->account_number) }}
                                    </span>
                                    @if (trim((string) $profileUser->account_number) !== '')
                                    <button type="button"
                                            onclick="toggleSensitiveData(this, {{ \Illuminate\Support\Js::from(trim((string) $profileUser->account_number)) }}, {{ \Illuminate\Support\Js::from($maskVal($profileUser->account_number)) }})"
                                            class="text-gray-400 hover:text-gray-600 cursor-pointer ml-2 p-0.5 rounded transition-colors inline-flex items-center"
                                            title="Toggle visibility" aria-label="Toggle Account Number visibility">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </button>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-col gap-[2px]">
                                <p class="font-label-sm text-label-sm text-secondary uppercase">Account Holder</p>
                                <p class="font-body-md text-body-md text-on-surface font-semibold">{{ $profileUser->bank_account_holder_name ?? '—' }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Statutory Info Card (Read-Only Lock & Admin Request Flow) -->
                <div class="widget-card">
                    <div class="widget-header flex items-center justify-between">
                        <div class="flex items-center gap-xs">
                            <span class="material-symbols-outlined text-primary text-[20px]" style="font-variation-settings:'FILL' 1;">verified_user</span>
                            <h2 class="font-headline-md text-headline-md text-on-surface">Statutory Information</h2>
                        </div>
                        @if ($isStatutoryLocked)
                            <div class="flex items-center gap-2">
                                <span class="role-badge staff flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[14px]">lock</span>
                                    Locked
                                </span>
                                @if ($pendingStatutoryRequest)
                                    <button type="button" disabled
                                            class="px-3 py-1.5 bg-gray-200 text-gray-500 text-xs font-bold rounded-lg flex items-center gap-1 cursor-not-allowed opacity-75"
                                            title="A statutory update request is already pending Admin review. Cancel it to submit a new one.">
                                        <span class="material-symbols-outlined text-[15px]">lock</span>
                                        Update Statutory Details
                                    </button>
                                @else
                                    <button type="button" onclick="openStatutoryChangeModal()"
                                            class="px-3 py-1.5 bg-primary text-white text-xs font-bold rounded-lg hover:bg-primary-container hover:text-on-primary transition-all flex items-center gap-1 shadow-sm">
                                        <span class="material-symbols-outlined text-[15px]">edit_document</span>
                                        Update Statutory Details
                                    </button>
                                @endif
                            </div>
                        @else
                            <span class="role-badge staff">Self-Service</span>
                        @endif
                    </div>

                    <div class="widget-body">
                        @if ($pendingStatutoryRequest)
                            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-3 text-xs flex items-center gap-2.5 mb-4">
                                <span class="material-symbols-outlined text-amber-600 text-[20px] shrink-0">pending_actions</span>
                                <div>
                                    <p class="font-bold">Statutory Update Request Pending Admin Review</p>
                                    <p class="text-[11px] text-amber-700 mt-0.5">
                                        Submitted on {{ $pendingStatutoryRequest->created_at?->format('Y-m-d H:i:s.0') }} &bull; Justification: {{ $pendingStatutoryRequest->justification }}
                                    </p>
                                </div>
                                <form action="{{ route('profile.statutory.cancel') }}" method="POST" class="ml-auto shrink-0">
                                    @csrf
                                    <button type="submit" onclick="return confirm('Cancel this pending request? You can then submit a new one.');"
                                            class="px-3 py-1.5 bg-white text-red-700 border border-red-200 text-xs font-bold rounded-lg hover:bg-red-50 transition-colors">
                                        Cancel Request
                                    </button>
                                </form>
                            </div>
                        @endif

                        @if ($isStatutoryLocked)
                            <!-- Read-Only Locked Display -->
                            <p class="font-body-md text-body-md text-secondary mb-md">
                                Your statutory records are locked and stored securely. To submit adjustments, click <strong>Update Statutory Details</strong> above to request Admin approval.
                            </p>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-md">
                                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                                    <p class="font-label-sm text-label-sm text-secondary uppercase">KWSP / EPF Number</p>
                                    <div class="flex items-center mt-1">
                                        <span class="text-base font-bold text-gray-900 font-mono"
                                              data-state="masked"
                                              data-raw="{{ trim((string) $profileUser->kwsp_number) }}">
                                            {{ $maskVal($profileUser->kwsp_number) }}
                                        </span>
                                        @if (trim((string) $profileUser->kwsp_number) !== '')
                                        <button type="button"
                                                onclick="toggleSensitiveData(this, {{ \Illuminate\Support\Js::from(trim((string) $profileUser->kwsp_number)) }}, {{ \Illuminate\Support\Js::from($maskVal($profileUser->kwsp_number)) }})"
                                                class="text-gray-400 hover:text-gray-600 cursor-pointer ml-2 p-0.5 rounded transition-colors inline-flex items-center"
                                                title="Toggle visibility" aria-label="Toggle KWSP Number visibility">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-gray-400 mt-1">Employees' Provident Fund</p>
                                </div>
                                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                                    <p class="font-label-sm text-label-sm text-secondary uppercase">SOCSO Number</p>
                                    <div class="flex items-center mt-1">
                                        <span class="text-base font-bold text-gray-900 font-mono"
                                              data-state="masked"
                                              data-raw="{{ trim((string) $profileUser->socso_number) }}">
                                            {{ $maskVal($profileUser->socso_number) }}
                                        </span>
                                        @if (trim((string) $profileUser->socso_number) !== '')
                                        <button type="button"
                                                onclick="toggleSensitiveData(this, {{ \Illuminate\Support\Js::from(trim((string) $profileUser->socso_number)) }}, {{ \Illuminate\Support\Js::from($maskVal($profileUser->socso_number)) }})"
                                                class="text-gray-400 hover:text-gray-600 cursor-pointer ml-2 p-0.5 rounded transition-colors inline-flex items-center"
                                                title="Toggle visibility" aria-label="Toggle SOCSO Number visibility">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-gray-400 mt-1">Social Security Organization</p>
                                </div>
                                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                                    <p class="font-label-sm text-label-sm text-secondary uppercase">LHDN / Income Tax No.</p>
                                    <div class="flex items-center mt-1">
                                        <span class="text-base font-bold text-gray-900 font-mono"
                                              data-state="masked"
                                              data-raw="{{ trim((string) $profileUser->tax_number) }}">
                                            {{ $maskVal($profileUser->tax_number) }}
                                        </span>
                                        @if (trim((string) $profileUser->tax_number) !== '')
                                        <button type="button"
                                                onclick="toggleSensitiveData(this, {{ \Illuminate\Support\Js::from(trim((string) $profileUser->tax_number)) }}, {{ \Illuminate\Support\Js::from($maskVal($profileUser->tax_number)) }})"
                                                class="text-gray-400 hover:text-gray-600 cursor-pointer ml-2 p-0.5 rounded transition-colors inline-flex items-center"
                                                title="Toggle visibility" aria-label="Toggle Tax Number visibility">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-gray-400 mt-1">LHDN Tax Reference</p>
                                </div>
                            </div>
                        @else
                            <!-- First-Time Initial Submission Form -->
                            <p class="font-body-md text-body-md text-secondary mb-md">
                                Please record your statutory contribution numbers below. Once submitted, numbers are locked to ensure payroll integrity.
                            </p>

                            <form action="{{ route('profile.statutory.update') }}" method="POST"
                                  id="statutoryForm" class="flex flex-col gap-md">
                                @csrf
                                <input type="hidden" name="action" value="updateStatutory" />

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-md">
                                    <div class="flex flex-col gap-xs">
                                        <label class="glosev-label" for="kwspNumber">KWSP / EPF Number</label>
                                        <input id="kwspNumber" name="kwspNumber" type="text"
                                               pattern="[0-9]{7,14}" minlength="7" maxlength="14"
                                               title="KWSP must be between 7 and 14 numeric digits"
                                               value="{{ $profileUser->kwsp_number ?? '' }}"
                                               placeholder="e.g. 123456789"
                                               class="glosev-input appearance-none" />
                                        <span class="validation-msg hidden text-[11px] text-red-500 font-medium">KWSP must be between 7 and 14 numeric digits.</span>
                                        <p class="font-label-sm text-label-sm text-secondary">Employees' Provident Fund</p>
                                    </div>

                                    <div class="flex flex-col gap-xs">
                                        <label class="glosev-label" for="socsoNumber">SOCSO Number</label>
                                        <input id="socsoNumber" name="socsoNumber" type="text"
                                               pattern="[0-9]{12}" minlength="12" maxlength="12"
                                               title="SOCSO must be exactly 12 numeric digits"
                                               value="{{ $profileUser->socso_number ?? '' }}"
                                               placeholder="e.g. 950101145566"
                                               class="glosev-input appearance-none" />
                                        <span class="validation-msg hidden text-[11px] text-red-500 font-medium">SOCSO must be exactly 12 numeric digits.</span>
                                        <p class="font-label-sm text-label-sm text-secondary">Social Security Organization</p>
                                    </div>

                                    <div class="flex flex-col gap-xs">
                                        <label class="glosev-label" for="taxNumber">LHDN / Income Tax No.</label>
                                        <input id="taxNumber" name="taxNumber" type="text"
                                               pattern="(IG|ig|SG|sg|OG|og|D|d)?[0-9]{9,12}" minlength="9" maxlength="15"
                                               title="LHDN must be 9-12 digits, optionally prefixed with IG, SG, OG, or D"
                                               value="{{ $profileUser->tax_number ?? '' }}"
                                               placeholder="e.g. IG12345678010"
                                               class="glosev-input appearance-none" />
                                        <span class="validation-msg hidden text-[11px] text-red-500 font-medium">LHDN must be 9-12 digits, optionally prefixed with IG, SG, OG, or D.</span>
                                        <p class="font-label-sm text-label-sm text-secondary">LHDN Income Tax reference</p>
                                    </div>
                                </div>

                                <div class="flex justify-end pt-sm border-t border-outline-variant">
                                    <button id="saveStatutoryBtn" type="submit"
                                            class="btn-primary appearance-none">
                                        <span class="material-symbols-outlined text-[18px]" style="font-variation-settings:'FILL' 1;">save</span>
                                        Save &amp; Lock Statutory Info
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>

                <!-- ── Assigned Devices & Hardware Compartment (Module 2.4) ──────────── -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[22px]">devices</span>
                        Company Equipment &amp; Assigned Hardware
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">Record company-issued hardware, laptops, and peripheral assets.</p>
                </div>
                <button type="button" onclick="openAddAssetModal()"
                        class="px-3.5 py-1.5 bg-primary text-white text-xs font-bold rounded-lg hover:bg-primary-container transition-all flex items-center gap-1.5 shadow-sm self-start sm:self-auto">
                    <span class="material-symbols-outlined text-[16px] m-hide-phone">add</span>
                    + Add Asset
                </button>
            </div>
            
            
                @if ($assignedAssets->isEmpty())
                    <!-- Alert Prompt When Empty -->
                    <div class="bg-amber-50 border-l-4 border-amber-500 p-4 rounded-r-lg mb-5 text-amber-900">
                        <div class="flex items-center gap-2 font-bold text-sm text-amber-800">
                            <span class="material-symbols-outlined text-amber-600 text-[20px]">warning</span>
                            Action Required: No Company Assets Logged
                        </div>
                        <p class="text-xs text-amber-700 mt-1">
                            You currently have no company-issued equipment recorded in your profile. Please log any devices or hardware issued to you using the quick registration form below.
                        </p>
                    </div>

                    <!-- Inline Quick Asset Form -->
                    <form action="{{ route('profile.assets.store') }}" method="POST"
                          class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 p-4 bg-gray-50 border border-gray-200 rounded-xl mb-4">
                        @csrf
                        <input type="hidden" name="action" value="addAsset" />
                        <div>
                            <label class="block text-[11px] font-bold text-gray-500 uppercase mb-1">Asset Type / Model *</label>
                            <input type="text" name="model_name" required placeholder="e.g. Dell Latitude 5420"
                                   class="glosev-input text-xs w-full" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-gray-500 uppercase mb-1">Serial Number</label>
                            <input type="text" name="serial_number" placeholder="e.g. SN-8927401"
                                   class="glosev-input text-xs w-full" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-gray-500 uppercase mb-1">Remark / Received Date</label>
                            <input type="text" name="remark" placeholder="e.g. Issued on 12/10/2026"
                                   class="glosev-input text-xs w-full" />
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="btn-primary text-xs w-full flex items-center justify-center gap-1.5 h-[38px]">
                                <span class="material-symbols-outlined text-[16px]">save</span>
                                Register Asset
                            </button>
                        </div>
                    </form>
                
                @else
                    <!-- Asset Table -->
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-left text-sm m-cards">
                            <thead class="bg-gray-50 text-gray-700">
                                <tr>
                                    <th scope="col" class="px-4 py-3 font-semibold">Model Name / Device</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Serial Number</th>
                                    <th scope="col" class="px-4 py-3 font-semibold">Remark / Condition</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach ($assignedAssets as $asset)
                                    <tr class="hover:bg-gray-50 transition-colors">
                                        <td class="px-4 py-3 font-medium text-gray-900 whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <span class="material-symbols-outlined text-gray-400 text-[18px]">devices</span>
                                                <span>{{ $asset->model_name }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-gray-600 font-mono text-xs whitespace-nowrap">
                                            <span class="bg-gray-100 text-gray-800 px-2.5 py-1 rounded border border-gray-200">
                                                {{ (string) $asset->serial_number !== '' ? $asset->serial_number : '—' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-gray-600">
                                            {{ (string) $asset->remark !== '' ? $asset->remark : '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            
        </div>

            </div>

        </div>

        <!-- Security Notice (Data Privacy & Statutory Protection) -->
        <div class="bg-primary-fixed rounded-xl p-md flex items-start gap-sm mt-6">
            <span class="material-symbols-outlined text-primary text-[22px] shrink-0 mt-[1px]"
                  style="font-variation-settings:'FILL' 1;">shield</span>
            <div>
                <p class="font-label-md text-label-md text-on-surface font-semibold mb-xs">Data Privacy &amp; Statutory Protection</p>
                <p class="font-body-md text-body-md text-secondary">
                    Your financial and statutory information is encrypted at rest and accessible only to authorised HR personnel. Modification requests undergo strict Administrative verification.
                </p>
            </div>
        </div>

    @endsection

@push('scripts')
<!-- ═══════════════════════════════════════════════════════════════════════════
     MODAL: UPDATE BANK DETAILS
═══════════════════════════════════════════════════════════════════════════ -->
<div id="updateBankModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeUpdateBankModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 border border-gray-200 flex flex-col gap-4">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-[22px]">account_balance</span>
                <h3 class="text-base font-bold text-gray-900">Update Bank Details</h3>
            </div>
            <button type="button" onclick="closeUpdateBankModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>

        <form action="{{ route('profile.bank.request') }}" method="POST" id="updateBankForm" onsubmit="return validateBankSubmit(event);" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="action" value="requestBankChange" />

            <div class="bg-amber-50 border border-amber-200 text-amber-900 p-3 rounded-lg text-xs flex items-start gap-2">
                <span class="material-symbols-outlined text-amber-600 text-[18px] shrink-0 mt-0.5">shield</span>
                <p>
                    Submitted banking detail amendments require review and approval by the Super Admin before master payroll records are updated.
                </p>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="modalBankName">Bank Name <span class="text-primary">*</span></label>
                <select id="modalBankName" name="bankName" required class="glosev-input text-xs bg-white">
                    @foreach (['Affin Bank', 'Alliance Bank', 'AmBank', 'Bank Islam', 'Bank Rakyat', 'Bank Simpanan Nasional (BSN)', 'CIMB Bank', 'GX Bank', 'Hong Leong Bank', 'HSBC Bank', 'Maybank (Malayan Banking)', 'Public Bank', 'RHB Bank', 'Standard Chartered', 'UOB (United Overseas Bank)'] as $b)
                        <option value="{{ $b }}" {{ strcasecmp((string) $profileUser->bank_name, $b) === 0 ? 'selected' : '' }}>{{ $b }}</option>
                    @endforeach
                </select>
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">Please select a bank.</span>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="bankAccountNumber">Account Number <span class="text-primary">*</span></label>
                <input type="text" id="bankAccountNumber" name="bankAccountNumber" 
                       required 
                       pattern="\d{10,16}" 
                       title="Please enter a valid bank account number (10 to 16 digits, numbers only)."
                       value="{{ $profileUser->account_number ?? '' }}"
                       placeholder="e.g. 164012345678" 
                       class="glosev-input text-xs" />
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">Please enter a valid bank account number (10 to 16 digits, numbers only).</span>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="modalAccountHolder">Account Holder Name <span class="text-primary">*</span></label>
                <input id="modalAccountHolder" name="bankAccountHolderName" type="text" required
                       value="{{ $profileUser->bank_account_holder_name ?? '' }}"
                       placeholder="e.g. John Doe" class="glosev-input text-xs" />
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">Account holder name is required.</span>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="closeUpdateBankModal()" class="btn-secondary text-xs">
                    Cancel
                </button>
                <button type="submit" class="btn-primary text-xs flex items-center gap-1">
                    <span class="material-symbols-outlined text-[16px]">send</span>
                    Submit for Super Admin Approval
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     MODAL 1: UPDATE STATUTORY DETAILS (CHANGE REQUEST FOR ADMIN APPROVAL)
═══════════════════════════════════════════════════════════════════════════ -->
<div id="statutoryChangeModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeStatutoryChangeModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 border border-gray-200 flex flex-col gap-4">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-[22px]">assignment_add</span>
                <h3 class="text-base font-bold text-gray-900">Request Statutory Details Update</h3>
            </div>
            <button type="button" onclick="closeStatutoryChangeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>

        <form action="{{ route('profile.statutory.request') }}" method="POST" id="statutoryChangeForm" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="action" value="requestStatutoryChange" />

            <div class="bg-amber-50 border border-amber-200 text-amber-900 p-3 rounded-lg text-xs flex items-start gap-2">
                <span class="material-symbols-outlined text-amber-600 text-[18px] shrink-0 mt-0.5">shield</span>
                <p>
                    Changes will be submitted to HR Administration for review and approval before master payroll records are updated.
                </p>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="chgKwsp">New KWSP / EPF Number</label>
                <input id="chgKwsp" name="kwspNumber" type="text"
                       pattern="[0-9]{7,14}" minlength="7" maxlength="14"
                       title="KWSP must be between 7 and 14 numeric digits"
                       value="{{ $profileUser->kwsp_number ?? '' }}"
                       placeholder="e.g. 123456789" class="glosev-input text-xs" />
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">KWSP must be between 7 and 14 numeric digits.</span>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="chgSocso">New SOCSO Number</label>
                <input id="chgSocso" name="socsoNumber" type="text"
                       pattern="[0-9]{12}" minlength="12" maxlength="12"
                       title="SOCSO must be exactly 12 numeric digits"
                       value="{{ $profileUser->socso_number ?? '' }}"
                       placeholder="e.g. 950101145566" class="glosev-input text-xs" />
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">SOCSO must be exactly 12 numeric digits.</span>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="chgTax">New LHDN / Income Tax Number</label>
                <input id="chgTax" name="taxNumber" type="text"
                       pattern="(IG|ig|SG|sg|OG|og|D|d)?[0-9]{9,12}" minlength="9" maxlength="15"
                       title="LHDN must be 9-12 digits, optionally prefixed with IG, SG, OG, or D"
                       value="{{ $profileUser->tax_number ?? '' }}"
                       placeholder="e.g. IG12345678010" class="glosev-input text-xs" />
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">LHDN must be 9-12 digits, optionally prefixed with IG, SG, OG, or D.</span>
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="chgJustification">Reason for Change / Justification <span class="text-primary">*</span></label>
                <textarea id="chgJustification" name="justification" rows="3" required minlength="5"
                          placeholder="Please explain the reason for this statutory change (e.g. initial typo correction, newly issued tax file number)..."
                          class="glosev-input text-xs"></textarea>
                <span class="validation-msg hidden text-[11px] text-red-500 font-medium">Please provide a valid justification (minimum 5 characters).</span>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="closeStatutoryChangeModal()" class="btn-secondary text-xs">
                    Cancel
                </button>
                <button type="submit" class="btn-primary text-xs flex items-center gap-1">
                    <span class="material-symbols-outlined text-[16px]">send</span>
                    Submit for Admin Approval
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     MODAL 2: DYNAMIC ADD ASSET MODAL (+ Button)
═══════════════════════════════════════════════════════════════════════════ -->
<div id="addAssetModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeAddAssetModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-md bg-white rounded-2xl shadow-2xl p-6 border border-gray-200 flex flex-col gap-4">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-[22px]">laptop_mac</span>
                <h3 class="text-base font-bold text-gray-900">Register Company Asset</h3>
            </div>
            <button type="button" onclick="closeAddAssetModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>

        <form action="{{ route('profile.assets.store') }}" method="POST" id="addAssetForm" class="flex flex-col gap-4">
            @csrf

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="addModelName">Asset Type / Model Name <span class="text-primary">*</span></label>
                <input id="addModelName" name="model_name" type="text" required
                       placeholder="e.g. MacBook Pro 14, Dell UltraSharp 27" class="glosev-input text-xs" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="addSerialNumber">Serial Number / Asset Tag</label>
                <input id="addSerialNumber" name="serial_number" type="text"
                       placeholder="e.g. C02G709MD6R8" class="glosev-input text-xs" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="addRemark">Received Date / Condition / Remark</label>
                <input id="addRemark" name="remark" type="text"
                       placeholder="e.g. Issued on 15 Oct 2026 with charger and adapter" class="glosev-input text-xs" />
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="closeAddAssetModal()" class="btn-secondary text-xs">
                    Cancel
                </button>
                <button type="submit" class="btn-primary text-xs flex items-center gap-1">
                    <span class="material-symbols-outlined text-[16px]">add_circle</span>
                    Save Equipment Record
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     MODAL 3: EDIT CONTACT & BANKING MODAL (Dropdown Selectors)
═══════════════════════════════════════════════════════════════════════════ -->
<div id="editContactModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeEditContactModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 border border-gray-200 flex flex-col gap-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-[22px]">manage_accounts</span>
                <h3 class="text-base font-bold text-gray-900">Edit Contact Information</h3>
            </div>
            <button type="button" onclick="closeEditContactModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>

        <form action="{{ route('profile.contact.update') }}" method="POST" id="editContactForm" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="action" value="updateContact" />

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="editPhone">Phone Number</label>
                <input id="editPhone" name="phoneNumber" type="text"
                       value="{{ $profileUser->phone_number ?? '' }}"
                       class="glosev-input text-xs" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label" for="editAddress">Address</label>
                <textarea id="editAddress" name="address" rows="2"
                          class="glosev-input text-xs">{{ $profileUser->address ?? '' }}</textarea>
            </div>

            <!-- Emergency Contact -->
            <div class="border-t border-gray-100 pt-3 flex flex-col gap-3">
                <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Emergency Contact</h4>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="flex flex-col gap-1">
                        <label class="glosev-label" for="editEmgName">Contact Name</label>
                        <input id="editEmgName" name="emergencyContactName" type="text"
                               value="{{ $profileUser->emergency_contact_name ?? '' }}"
                               class="glosev-input text-xs" />
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="glosev-label" for="editEmgRel">Relationship</label>
                        <select id="editEmgRel" name="emergencyContactRelation" class="glosev-input text-xs bg-white">
                            
                            <option value="Spouse" {{ strcasecmp((string) $profileUser->emergency_contact_relation, 'Spouse') === 0 ? 'selected' : '' }}>Spouse</option>
                            <option value="Parent" {{ strcasecmp((string) $profileUser->emergency_contact_relation, 'Parent') === 0 ? 'selected' : '' }}>Parent</option>
                            <option value="Sibling" {{ strcasecmp((string) $profileUser->emergency_contact_relation, 'Sibling') === 0 ? 'selected' : '' }}>Sibling</option>
                            <option value="Friend" {{ strcasecmp((string) $profileUser->emergency_contact_relation, 'Friend') === 0 ? 'selected' : '' }}>Friend</option>
                            <option value="Relatives" {{ strcasecmp((string) $profileUser->emergency_contact_relation, 'Relatives') === 0 ? 'selected' : '' }}>Relatives</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <label class="glosev-label" for="editEmgPhone">Emergency Phone</label>
                    <input id="editEmgPhone" name="emergencyContactPhone" type="text"
                           value="{{ $profileUser->emergency_contact_phone ?? '' }}"
                           class="glosev-input text-xs" />
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="closeEditContactModal()" class="btn-secondary text-xs">
                    Cancel
                </button>
                <button type="submit" class="btn-primary text-xs flex items-center gap-1">
                    <span class="material-symbols-outlined text-[16px]">save</span>
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
'use strict';
// Toast auto-dismiss
(function () {
    var toast = document.getElementById('profileToast');
    if (toast) { setTimeout(function () { toast.classList.add('toast-hidden'); }, 6000); }
})();

// Submit guard for initial statutory
var stForm = document.getElementById('statutoryForm');
if (stForm) {
    stForm.addEventListener('submit', function () {
        var btn = document.getElementById('saveStatutoryBtn');
        if (btn && !btn.disabled) {
            btn.disabled = true;
            btn.classList.add('opacity-60', 'cursor-not-allowed');
            btn.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span>&nbsp;Saving&hellip;';
        }
    });
}

function openUpdateBankModal() {
    document.getElementById('updateBankModal').classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeUpdateBankModal() {
    document.getElementById('updateBankModal').classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function openStatutoryChangeModal() {
    document.getElementById('statutoryChangeModal').classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeStatutoryChangeModal() {
    document.getElementById('statutoryChangeModal').classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function openAddAssetModal() {
    document.getElementById('addAssetModal').classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeAddAssetModal() {
    document.getElementById('addAssetModal').classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function openEditContactModal() {
    document.getElementById('editContactModal').classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeEditContactModal() {
    document.getElementById('editContactModal').classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeUpdateBankModal();
        closeStatutoryChangeModal();
        closeAddAssetModal();
        closeEditContactModal();
    }
});

function toggleSensitiveData(btn, rawVal, maskedVal) {
    if (!btn) return;
    var container = btn.parentElement;
    var textEl = container.querySelector('[data-state]');
    if (!textEl) return;

    var isMasked = textEl.getAttribute('data-state') === 'masked';
    if (isMasked) {
        textEl.textContent = rawVal || textEl.getAttribute('data-raw') || '';
        textEl.setAttribute('data-state', 'unmasked');
        btn.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">' +
            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />' +
            '</svg>';
        btn.setAttribute('title', 'Hide sensitive data');
    } else {
        textEl.textContent = maskedVal;
        textEl.setAttribute('data-state', 'masked');
        btn.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">' +
            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />' +
            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />' +
            '</svg>';
        btn.setAttribute('title', 'Show sensitive data');
    }
}

function validateFormInputs(form) {
    if (!form) return true;
    var inputs = form.querySelectorAll('input, textarea, select');
    var isValid = true;
    var firstInvalid = null;

    inputs.forEach(function(input) {
        if (input.type === 'hidden' || input.type === 'submit') return;

        input.classList.remove('border-red-500', 'ring-1', 'ring-red-500');
        var parent = input.parentElement;
        var errorMsg = parent ? parent.querySelector('.validation-msg') : null;
        if (errorMsg) errorMsg.classList.add('hidden');

        if (!input.checkValidity()) {
            isValid = false;
            if (!firstInvalid) firstInvalid = input;
            input.classList.add('border-red-500', 'ring-1', 'ring-red-500');
            if (errorMsg) errorMsg.classList.remove('hidden');
        }
    });

    if (!isValid && firstInvalid) {
        firstInvalid.focus();
    }
    return isValid;
}

document.addEventListener('input', function(e) {
    if (e.target && e.target.matches('input, textarea, select')) {
        e.target.classList.remove('border-red-500', 'ring-1', 'ring-red-500');
        var parent = e.target.parentElement;
        var errorMsg = parent ? parent.querySelector('.validation-msg') : null;
        if (errorMsg) errorMsg.classList.add('hidden');
    }
});

function validateBankSubmit(event) {
    const accNumInput = document.getElementById('bankAccountNumber');
    if (!accNumInput) return true;
    const regex = /^\d{10,16}$/;
    const val = accNumInput.value ? accNumInput.value.trim() : '';

    if (!regex.test(val)) {
        if (event) {
            event.preventDefault(); // Stop form submission
            if (event.stopPropagation) event.stopPropagation();
        }
        accNumInput.classList.add('border-red-500', 'ring-1', 'ring-red-500');
        var parent = accNumInput.parentElement;
        var errorMsg = parent ? parent.querySelector('.validation-msg') : null;
        if (errorMsg) {
            errorMsg.classList.remove('hidden');
        }
        alert("Invalid format: Account number must contain only numbers (10-16 digits).");
        accNumInput.focus();
        return false;
    }
    return true;
}

['updateBankForm', 'statutoryChangeForm', 'statutoryForm', 'editContactForm'].forEach(function(formId) {
    var form = document.getElementById(formId);
    if (form) {
        form.addEventListener('submit', function(e) {
            if (formId === 'updateBankForm') {
                if (!validateBankSubmit(e)) {
                    e.preventDefault();
                    e.stopPropagation();
                    return;
                }
            }
            if (!validateFormInputs(form)) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }
});
</script>

@endpush
