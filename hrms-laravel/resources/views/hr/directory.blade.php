{{-- Replaces: hrms-java/HRMS/web/hr_directory.jsp --}}
@extends('layouts.app')

@section('mainClass', 'px-lg md:px-[32px] py-xl')

@push('head')
<!-- jsPDF & AutoTable for Native Government Dossier PDF Generation -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
@endpush

@section('content')
@php
    $dashToast = $error ?? $message;
    $isError = $error !== null;
@endphp
@if ($dashToast !== null)
<div id="dashToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border text-body-md font-semibold
            max-w-sm w-[calc(100%-2rem)] {{ $isError ? 'bg-error-container border-outline-variant text-on-error-container' : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed' }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $isError ? 'error' : 'check_circle' }}</span>
    <span class="flex-1">{{ $dashToast }}</span>
    <button onclick="document.getElementById('dashToast').classList.add('toast-hidden')"
            aria-label="Dismiss notification"
            class="ml-auto hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif
        <!-- Page Intro -->
        <div class="mb-xl flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-on-surface tracking-tight">HR Employee Directory</h1>
                <p class="font-body-md text-body-md text-secondary mt-1">
                    Showing <strong>{{ count($employees) }}</strong> onboarded staff.
                    Click any employee's name or <em>View Profile</em> to audit contact, statutory records, and assigned hardware.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-primary-fixed text-primary border border-primary/20 flex items-center gap-1.5 shadow-sm">
                    <span class="material-symbols-outlined text-[16px]">verified_user</span>
                    HR Audit Mode
                </span>
            </div>
        </div>

        <!-- Employee Table Card -->
        <div class="widget-card overflow-hidden shadow-sm border border-outline-variant bg-surface rounded-xl">
            <div class="widget-header flex items-center justify-between px-6 py-4 border-b border-outline-variant bg-surface-container-low">
                <div class="flex items-center gap-sm">
                    <span class="material-symbols-outlined text-primary text-[20px]"
                          style="font-variation-settings:'FILL' 1;">badge</span>
                    <h2 class="font-headline-md text-headline-md text-on-surface font-semibold">Active &amp; Onboarded Staff</h2>
                </div>
                <span class="font-label-sm text-label-sm text-secondary">
                    FY {{ now()->year }}
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left m-cards" aria-label="Employee directory table">
                    <thead>
                        <tr class="border-b border-outline-variant bg-surface-container">
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider" data-m="hide">#</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Full Name</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Department</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Role</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Employment Type</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider">Hire Date</th>
                            <th class="py-sm px-md font-label-sm text-label-sm text-secondary uppercase tracking-wider text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @if (count($employees) === 0)
                        <tr>
                            <td colspan="7" class="py-xl px-md text-center">
                                <div class="flex flex-col items-center gap-sm text-secondary">
                                    <span class="material-symbols-outlined text-[48px]" style="font-variation-settings:'FILL' 0;">group_off</span>
                                    <p class="font-semibold text-on-surface">No onboarded employees found</p>
                                    <p class="font-body-md text-body-md">Employees will appear here once they complete the onboarding flow.</p>
                                </div>
                            </td>
                        </tr>
                        @else
                        @foreach ($employees as $emp)
                        @php
                            $empTypeBadge = ['Permanent' => 'role-badge staff', 'Contract' => 'role-badge supervisor', 'Intern' => 'role-badge hr'][$emp->employment_type] ?? '';
                        @endphp
                        <tr class="hover:bg-surface-container-lowest transition-colors">
                            <td class="py-sm px-md font-body-md text-body-md text-secondary">{{ $loop->iteration }}</td>
                            <td class="py-sm px-md">
                                <button type="button"
                                        onclick="viewEmployeeProfile({{ $emp->id }})"
                                        class="flex items-center gap-sm text-left group cursor-pointer focus:outline-none"
                                        title="Click to view detailed profile and assigned equipment">
                                    <div class="w-8 h-8 rounded-full bg-primary-fixed text-primary flex items-center justify-center font-bold text-[12px] shrink-0 group-hover:scale-105 transition-transform shadow-soft">
                                        {{ ($emp->full_name ?? '') !== '' ? mb_strtoupper(mb_substr($emp->full_name, 0, 1)) : '?' }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-[14px] text-on-surface group-hover:text-primary transition-colors flex items-center gap-1">
                                            {{ $emp->full_name ?? '—' }}
                                            <span class="material-symbols-outlined text-[14px] text-secondary group-hover:text-primary opacity-0 group-hover:opacity-100 transition-opacity">open_in_new</span>
                                        </p>
                                        <p class="font-body-md text-body-md text-secondary">{{ $emp->email ?? '—' }}</p>
                                    </div>
                                </button>
                            </td>
                            <td class="py-sm px-md font-body-md text-body-md text-on-surface">
                                {{ $emp->department_name ?? '—' }}
                            </td>
                            <td class="py-sm px-md font-body-md text-body-md text-on-surface">
                                {{ $emp->role_name ?? '—' }}
                            </td>
                            <td class="py-sm px-md">
                                @if ($emp->employment_type !== null)
                                <span class="{{ $empTypeBadge }}">{{ $emp->employment_type }}
                                    @if ($emp->employment_type === 'Intern' && $emp->intern_duration > 0)
                                    ({{ $emp->intern_duration }}mo)
                                    @endif
                                </span>
                                @else
                                <span class="text-secondary">—</span>
                                @endif
                            </td>
                            <td class="py-sm px-md font-body-md text-body-md text-on-surface">{{ $emp->hire_date ? date('d M Y', strtotime($emp->hire_date)) : '—' }}</td>
                            <!-- Task 2: Injected View IC and View CV secondary buttons alongside View Profile -->
                            <td class="py-sm px-md text-right">
                                <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                    <button type="button"
                                            id="view-profile-btn-{{ $emp->id }}"
                                            onclick="viewEmployeeProfile({{ $emp->id }})"
                                            class="inline-flex items-center gap-1 px-2.5 py-1
                                                   bg-surface-container hover:bg-surface-container-high border border-outline-variant text-on-surface rounded
                                                   font-label-sm text-xs font-semibold
                                                   active:scale-[0.97] transition-all focus:outline-none focus:ring-2 focus:ring-primary cursor-pointer shadow-soft"
                                            title="View profile dossier and asset handover for {{ $emp->full_name }}">
                                        <span class="material-symbols-outlined text-[15px] text-primary">visibility</span>
                                        View Profile
                                    </button>
                                    <a href="{{ url('/hr/documents/view') }}?type=ic&userId={{ $emp->id }}"
                                       target="_blank"
                                       class="inline-flex items-center gap-1 px-2 py-1 bg-white border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50 hover:border-gray-400 transition-colors shadow-soft"
                                       title="View IC / Passport document in new tab">
                                        <span class="material-symbols-outlined text-[15px] text-gray-500">badge</span>
                                        View IC
                                    </a>
                                    <a href="{{ url('/hr/documents/view') }}?type=cv&userId={{ $emp->id }}"
                                       target="_blank"
                                       class="inline-flex items-center gap-1 px-2 py-1 bg-white border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50 hover:border-gray-400 transition-colors shadow-soft"
                                       title="View Resume / CV document in new tab">
                                        <span class="material-symbols-outlined text-[15px] text-gray-500">description</span>
                                        View CV
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                        @endif
                    </tbody>
                </table>
            </div>

            <div class="px-md py-sm border-t border-outline-variant bg-surface-container">
                <p class="font-body-md text-body-md text-secondary">
                    HR Audit Notice: Click any staff member's record to review sensitive personal data, statutory numbers, and hardware assets.
                </p>
            </div>
        </div>
@endsection

@section('afterMain')
    <!-- Footer -->
    <footer class="px-lg md:px-[32px] py-md border-t border-outline-variant mt-auto">
        <p class="font-body-md text-body-md text-secondary text-center">
            &copy; {{ now()->year }} Glosev Corporation &middot; HRMS v2.0
            <span class="mx-xs">&middot;</span>
            <a href="#" class="hover:underline focus:outline-none">Privacy Policy</a>
        </p>
    </footer>
@endsection

@push('scripts')
<!-- ───────────────────────────────────────────────────────────────────────── -->
<!-- Master-Detail Modal: Detailed Profile & Asset Handover View              -->
<!-- ───────────────────────────────────────────────────────────────────────── -->
<div id="profileModal"
     class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm hidden"
     role="dialog"
     aria-modal="true"
     aria-labelledby="modalFullName">

    <div class="bg-white border border-gray-200 rounded-2xl shadow-2xl max-w-4xl w-full max-h-[92vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        
        <!-- Modal Top Bar / Header -->
        <div class="px-6 py-5 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <div id="modalAvatar" class="w-12 h-12 rounded-full bg-red-100 text-red-700 flex items-center justify-center font-bold text-lg shrink-0 border border-red-200 shadow-sm">
                    ?
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 id="modalFullName" class="text-xl font-bold text-gray-900 tracking-tight">Employee Name</h2>
                        <span id="modalEmpTypeBadge" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-800">Permanent</span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">Confidential HR Dossier</span>
                    </div>
                    <div class="flex items-center gap-3 text-xs text-gray-500 mt-1">
                        <span id="modalRole" class="font-medium text-gray-700">Role</span>
                        <span>&bull;</span>
                        <span id="modalDepartment" class="text-gray-600">Department</span>
                        <span>&bull;</span>
                        <span id="modalEmail" class="text-gray-600">email@example.com</span>
                    </div>
                </div>
            </div>
            <button type="button"
                    onclick="closeProfileModal()"
                    class="text-gray-400 hover:text-gray-600 p-2 rounded-lg hover:bg-gray-200/60 transition-colors focus:outline-none cursor-pointer"
                    aria-label="Close modal">
                <span class="material-symbols-outlined text-[24px]">close</span>
            </button>
        </div>

        <!-- Modal Body (Scrollable) -->
        <div class="overflow-y-auto p-6 space-y-6">

            <!-- Loading State -->
            <div id="modalLoading" class="py-16 flex flex-col items-center justify-center gap-3 text-gray-500">
                <div class="w-9 h-9 border-4 border-red-600 border-t-transparent rounded-full animate-spin"></div>
                <p class="text-sm font-medium">Fetching employee profile, statutory numbers, and assigned equipment...</p>
            </div>

            <!-- Content Container (Hidden while loading) -->
            <div id="modalContent" class="space-y-6 hidden">
                
                <!-- Section 1 - Contact & Bio Card -->
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                    <div class="flex items-center gap-2 pb-3 mb-4 border-b border-gray-100">
                        <span class="material-symbols-outlined text-red-600 text-[20px]">contact_phone</span>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-gray-800">1. Contact &amp; Bio Information</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
                        <div>
                            <span class="text-gray-400 font-medium block mb-1">Phone Number</span>
                            <span id="modalPhone" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>
                        <div>
                            <span class="text-gray-400 font-medium block mb-1">Date of Hire</span>
                            <span id="modalHireDate" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>
                        <div>
                            <span class="text-gray-400 font-medium block mb-1">Residential Address</span>
                            <span id="modalAddress" class="text-gray-900 font-semibold text-sm break-words">—</span>
                        </div>
                        <div>
                            <span class="text-gray-400 font-medium block mb-1">Emergency Contact Name</span>
                            <span id="modalEmergName" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>
                        <div>
                            <span class="text-gray-400 font-medium block mb-1">Emergency Phone</span>
                            <span id="modalEmergPhone" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>
                        <div>
                            <span class="text-gray-400 font-medium block mb-1">Emergency Relationship</span>
                            <span id="modalEmergRelation" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>
                    </div>

                    <!-- Direct Document Links inside Modal -->
                    <div class="flex items-center gap-2 mt-4 pt-3 border-t border-gray-100 flex-wrap">
                        <span class="text-gray-400 font-medium text-xs">Official Documents on File:</span>
                        <a id="modalViewIcLink" href="#" target="_blank"
                           class="inline-flex items-center gap-1 px-2.5 py-1 bg-white border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors shadow-soft">
                            <span class="material-symbols-outlined text-[15px] text-red-600">badge</span>
                            View IC / Passport
                        </a>
                        <a id="modalViewCvLink" href="#" target="_blank"
                           class="inline-flex items-center gap-1 px-2.5 py-1 bg-white border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors shadow-soft">
                            <span class="material-symbols-outlined text-[15px] text-blue-600">description</span>
                            View Resume / CV
                        </a>
                    </div>
                </div>

                <!-- Section 2 - Financial & Statutory Card (with Eye Icon unmasking) -->
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                    <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-red-600 text-[20px]">account_balance</span>
                            <h3 class="text-sm font-bold uppercase tracking-wider text-gray-800">2. Financial &amp; Statutory Identifiers</h3>
                        </div>
                        <span class="text-[11px] text-gray-500 italic flex items-center gap-1">
                            <span class="material-symbols-outlined text-[14px]">lock</span>
                            Masked by default &bull; Click eye icon to reveal raw numbers
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <!-- Bank Name -->
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100">
                            <span class="text-gray-400 font-medium block mb-1">Bank Name</span>
                            <span id="modalBankName" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>

                        <!-- Account Number (With Eye Unmask Toggle) -->
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100 flex items-center justify-between">
                            <div>
                                <span class="text-gray-400 font-medium block mb-1">Bank Account Number</span>
                                <span id="modalAccountNum" data-state="masked" data-raw="" class="text-gray-900 font-semibold font-mono text-sm">—</span>
                            </div>
                            <button type="button"
                                    onclick="toggleModalSensitiveData('modalAccountNum', this)"
                                    class="text-gray-400 hover:text-gray-700 p-1 rounded transition-colors cursor-pointer"
                                    title="Toggle account number visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>

                        <!-- Account Holder -->
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100">
                            <span class="text-gray-400 font-medium block mb-1">Account Holder Name</span>
                            <span id="modalAccountHolder" class="text-gray-900 font-semibold text-sm">—</span>
                        </div>

                        <!-- KWSP / EPF (With Eye Unmask Toggle) -->
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100 flex items-center justify-between">
                            <div>
                                <span class="text-gray-400 font-medium block mb-1">KWSP / EPF Number</span>
                                <span id="modalKwspNum" data-state="masked" data-raw="" class="text-gray-900 font-semibold font-mono text-sm">—</span>
                            </div>
                            <button type="button"
                                    onclick="toggleModalSensitiveData('modalKwspNum', this)"
                                    class="text-gray-400 hover:text-gray-700 p-1 rounded transition-colors cursor-pointer"
                                    title="Toggle KWSP visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>

                        <!-- SOCSO Number (With Eye Unmask Toggle) -->
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100 flex items-center justify-between">
                            <div>
                                <span class="text-gray-400 font-medium block mb-1">SOCSO Number</span>
                                <span id="modalSocsoNum" data-state="masked" data-raw="" class="text-gray-900 font-semibold font-mono text-sm">—</span>
                            </div>
                            <button type="button"
                                    onclick="toggleModalSensitiveData('modalSocsoNum', this)"
                                    class="text-gray-400 hover:text-gray-700 p-1 rounded transition-colors cursor-pointer"
                                    title="Toggle SOCSO visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>

                        <!-- Income Tax / LHDN (With Eye Unmask Toggle) -->
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100 flex items-center justify-between">
                            <div>
                                <span class="text-gray-400 font-medium block mb-1">Income Tax / LHDN No.</span>
                                <span id="modalTaxNum" data-state="masked" data-raw="" class="text-gray-900 font-semibold font-mono text-sm">—</span>
                            </div>
                            <button type="button"
                                    onclick="toggleModalSensitiveData('modalTaxNum', this)"
                                    class="text-gray-400 hover:text-gray-700 p-1 rounded transition-colors cursor-pointer"
                                    title="Toggle Income Tax visibility">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Section 3 - Asset Handover (Assigned Equipment) -->
                <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                    <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-red-600 text-[20px]">laptop_mac</span>
                            <h3 class="text-sm font-bold uppercase tracking-wider text-gray-800">3. Asset Handover &amp; Assigned Hardware</h3>
                        </div>
                        <span id="modalAssetCountBadge" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">0 Assets Assigned</span>
                    </div>

                    <div class="overflow-x-auto border border-gray-100 rounded-lg">
                        <table class="w-full border-collapse text-left text-xs m-cards" aria-label="Assigned equipment subtable">
                            <thead>
                                <tr class="bg-gray-50 border-b border-gray-200 text-gray-600">
                                    <th class="py-2.5 px-3 font-semibold uppercase tracking-wider" data-m="hide">#</th>
                                    <th class="py-2.5 px-3 font-semibold uppercase tracking-wider">Asset Type / Model</th>
                                    <th class="py-2.5 px-3 font-semibold uppercase tracking-wider">Serial Number / Asset Tag</th>
                                    <th class="py-2.5 px-3 font-semibold uppercase tracking-wider">Date Issued</th>
                                    <th class="py-2.5 px-3 font-semibold uppercase tracking-wider">Remarks / Notes</th>
                                </tr>
                            </thead>
                            <tbody id="modalAssetTableBody" class="divide-y divide-gray-100">
                                <tr>
                                    <td colspan="5" class="py-4 text-center text-gray-400 italic">No assets loaded</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Action Footer: Prominent Government-Style PDF Export Button -->
                <div class="pt-4 border-t border-gray-200">
                    <button type="button"
                            id="btnExportHrPdf"
                            onclick="exportHrProfilePdf(currentProfileUserId)"
                            class="bg-red-600 hover:bg-red-700 text-white font-bold py-2.5 px-4 rounded-lg w-full flex items-center justify-center gap-2 shadow-md hover:shadow-lg transition-all active:scale-[0.99] cursor-pointer">
                        <span class="material-symbols-outlined text-[20px]">picture_as_pdf</span>
                        Export Employee Record to PDF
                    </button>
                    <p class="text-center text-[11px] text-gray-400 mt-2">
                        Generates a formal, government-style confidential dossier with crisp black-and-white grids via native jsPDF &amp; AutoTable.
                    </p>
                </div>

            </div>

        </div>

    </div>
</div>

<script>
'use strict';

var logoBase64 = '{{ $logo }}';
var currentProfileUserId = null;
var currentEmployeeData = null;
var currentAssetsData = [];

(function () {
    var toast = document.getElementById('dashToast');
    if (toast) { setTimeout(function () { toast.classList.add('toast-hidden'); }, 6000); }
})();

// Helper function to mask sensitive statutory/bank data
function maskSensitive(val) {
    if (!val || val.trim() === '' || val === '—') return '—';
    var clean = val.trim();
    if (clean.length <= 4) return '••••';
    var visiblePart = clean.slice(-4);
    var maskedPart = '•'.repeat(Math.min(clean.length - 4, 8));
    return maskedPart + visiblePart;
}

// Eye-icon toggle unmasking logic
function toggleModalSensitiveData(elementId, btn) {
    var el = document.getElementById(elementId);
    if (!el) return;
    var raw = el.getAttribute('data-raw') || '';
    if (!raw || raw === '—') return;
    var state = el.getAttribute('data-state');
    var icon = btn.querySelector('.material-symbols-outlined');

    if (state === 'masked') {
        el.textContent = raw;
        el.setAttribute('data-state', 'unmasked');
        if (icon) icon.textContent = 'visibility_off';
    } else {
        el.textContent = maskSensitive(raw);
        el.setAttribute('data-state', 'masked');
        if (icon) icon.textContent = 'visibility';
    }
}

function setupSensitiveField(id, val) {
    var el = document.getElementById(id);
    if (!el) return;
    var raw = (val && val.trim() !== '') ? val.trim() : '—';
    el.setAttribute('data-raw', raw);
    el.setAttribute('data-state', 'masked');
    el.textContent = maskSensitive(raw);
}

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// ─────────────────────────────────────────────────────────────────────────────
// Fetch Employee Details via AJAX & Open Master-Detail Modal
// ─────────────────────────────────────────────────────────────────────────────
function viewEmployeeProfile(userId) {
    if (!userId) return;
    currentProfileUserId = userId;
    var modal = document.getElementById('profileModal');
    var loading = document.getElementById('modalLoading');
    var content = document.getElementById('modalContent');

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    loading.classList.remove('hidden');
    content.classList.add('hidden');

    fetch('{{ route('hr.directory.profile') }}?userId=' + userId, {
        headers: { 'Accept': 'application/json' }
    })
    .then(function(res) {
        if (!res.ok) throw new Error('HTTP error ' + res.status);
        return res.json();
    })
    .then(function(data) {
        if (!data.success || !data.employee) {
            alert(data.error || 'Failed to fetch employee details.');
            closeProfileModal();
            return;
        }

        currentEmployeeData = data.employee;
        currentAssetsData = data.assets || [];

        // Header
        var emp = data.employee;
        var initial = emp.fullName ? emp.fullName.charAt(0).toUpperCase() : '?';
        document.getElementById('modalAvatar').textContent = initial;
        document.getElementById('modalFullName').textContent = emp.fullName || '—';
        document.getElementById('modalRole').textContent = emp.roleName || '—';
        document.getElementById('modalDepartment').textContent = emp.departmentName || '—';
        document.getElementById('modalEmail').textContent = emp.email || '—';

        var typeBadge = document.getElementById('modalEmpTypeBadge');
        typeBadge.textContent = emp.employmentType || 'Standard';
        if (emp.employmentType === 'Permanent') {
            typeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800';
        } else if (emp.employmentType === 'Contract') {
            typeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800';
        } else if (emp.employmentType === 'Intern') {
            typeBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800';
            if (emp.internDuration > 0) {
                typeBadge.textContent = 'Intern (' + emp.internDuration + 'mo)';
            }
        }

        // Section 1: Contact
        document.getElementById('modalPhone').textContent = emp.phoneNumber || '—';
        document.getElementById('modalHireDate').textContent = emp.hireDate || '—';
        document.getElementById('modalAddress').textContent = emp.address || '—';
        document.getElementById('modalEmergName').textContent = emp.emergencyContactName || '—';
        document.getElementById('modalEmergPhone').textContent = emp.emergencyContactPhone || '—';
        document.getElementById('modalEmergRelation').textContent = emp.emergencyContactRelation || '—';

        // Update Direct Document Links in Modal
        document.getElementById('modalViewIcLink').href = '{{ url('/hr/documents/view') }}?type=ic&userId=' + userId;
        document.getElementById('modalViewCvLink').href = '{{ url('/hr/documents/view') }}?type=cv&userId=' + userId;

        // Section 2: Financial & Statutory
        document.getElementById('modalBankName').textContent = emp.bankName || '—';
        document.getElementById('modalAccountHolder').textContent = emp.bankAccountHolderName || '—';

        // Sensitive masked values
        setupSensitiveField('modalAccountNum', emp.accountNumber);
        setupSensitiveField('modalKwspNum', emp.kwspNumber);
        setupSensitiveField('modalSocsoNum', emp.socsoNumber);
        setupSensitiveField('modalTaxNum', emp.taxNumber);

        // Section 3: Asset Handover (Assigned Equipment)
        var assetTbody = document.getElementById('modalAssetTableBody');
        var assetBadge = document.getElementById('modalAssetCountBadge');
        assetBadge.textContent = currentAssetsData.length + ' Asset(s) Assigned';

        if (currentAssetsData.length === 0) {
            assetTbody.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-gray-400 italic">' +
                '<div class="flex flex-col items-center gap-1">' +
                '<span class="material-symbols-outlined text-[28px] text-gray-300">devices_off</span>' +
                '<span>No company hardware assets currently recorded for this employee.</span>' +
                '</div></td></tr>';
        } else {
            var rowsHtml = '';
            currentAssetsData.forEach(function(a, idx) {
                rowsHtml += '<tr class="hover:bg-gray-50/80 transition-colors">' +
                    '<td class="py-2.5 px-3 text-gray-500 font-mono">' + (idx + 1) + '</td>' +
                    '<td class="py-2.5 px-3 font-semibold text-gray-900">' + escapeHtml(a.modelName || '—') + '</td>' +
                    '<td class="py-2.5 px-3 font-mono text-gray-700 bg-gray-50/50">' + escapeHtml(a.serialNumber || '—') + '</td>' +
                    '<td class="py-2.5 px-3 text-gray-600">' + escapeHtml(a.dateIssued || '—') + '</td>' +
                    '<td class="py-2.5 px-3 text-gray-500 italic">' + escapeHtml(a.remark || '—') + '</td>' +
                    '</tr>';
            });
            assetTbody.innerHTML = rowsHtml;
        }

        loading.classList.add('hidden');
        content.classList.remove('hidden');
    })
    .catch(function(err) {
        console.error('Error fetching employee profile:', err);
        alert('Could not load profile details: ' + err.message);
        closeProfileModal();
    });
}

function closeProfileModal() {
    var modal = document.getElementById('profileModal');
    if (modal) modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeProfileModal();
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 1: Rebuild PDF as a Formal Government Document (Native jsPDF & autoTable)
// ─────────────────────────────────────────────────────────────────────────────
function exportHrProfilePdf(userId) {
    if (!window.jspdf || !window.jspdf.jsPDF) {
        alert('PDF generation engine is still loading. Please try again in a few moments.');
        return;
    }

    if (!currentEmployeeData) {
        alert('Please open an employee profile before exporting to PDF.');
        return;
    }

    var emp = currentEmployeeData;
    var assets = currentAssetsData || [];

    var jsPDF = window.jspdf.jsPDF;
    var doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });

    var pageWidth  = doc.internal.pageSize.getWidth();
    var pageHeight = doc.internal.pageSize.getHeight();
    var marginX    = 14;

    // 1. Draw the Logo
    if (logoBase64 && logoBase64.indexOf('data:image/') === 0) {
        try {
            doc.addImage(logoBase64, 'PNG', 14, 10, 40, 15);
        } catch (e) {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(16);
            doc.setTextColor(183, 19, 26);
            doc.text('GLOSEV HRMS', 14, 20);
        }
    } else {
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(16);
        doc.setTextColor(183, 19, 26);
        doc.text('GLOSEV HRMS', 14, 20);
    }

    // 2. Draw the Document Title (adjusted to align with the logo)
    doc.setFontSize(16);
    doc.setFont("helvetica", "bold");
    doc.setTextColor(0, 0, 0);
    doc.text("CONFIDENTIAL PERSONNEL DOSSIER", 196, 20, { align: "right" });

    // 3. Draw the horizontal divider line
    doc.setDrawColor(0, 0, 0);
    doc.setLineWidth(0.5);
    doc.line(14, 28, 196, 28);

    // Common stark B&W government grid styling matching Task 1 specification
    var govStyles = {
        fillColor: [255, 255, 255],
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.2, // Crisp, formal borders
        font: 'helvetica',
        fontSize: 8.5,
        cellPadding: 2.5
    };
    var govHeadStyles = {
        fillColor: [230, 230, 230],
        fontStyle: 'bold',
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.2,
        fontSize: 9
    };

    // ─── Table 1: Personal & Employment Record ──────────────────────────────
    var personalDataArray = [
        ['Full Legal Name', emp.fullName || '—', 'Employee Staff ID', '#' + (emp.id || 'N/A')],
        ['Department', emp.departmentName || '—', 'Designation / Role', emp.roleName || '—'],
        ['Employment Status', emp.employmentType + (emp.internDuration > 0 ? ' (' + emp.internDuration + ' months)' : ''), 'Date of Hire / Joining', emp.hireDate || '—'],
        ['Primary Email', emp.email || '—', 'Contact Phone', emp.phoneNumber || '—'],
        ['Residential Address', { content: emp.address || '—', colSpan: 3 }],
        ['Emergency Contact Person', (emp.emergencyContactName || '—') + (emp.emergencyContactRelation ? ' (' + emp.emergencyContactRelation + ')' : ''), 'Emergency Contact Phone', emp.emergencyContactPhone || '—']
    ];

    doc.autoTable({
        head: [[
            { content: '1. PERSONAL & EMPLOYMENT RECORD', colSpan: 4, styles: { halign: 'left', fontStyle: 'bold' } }
        ]],
        body: personalDataArray,
        theme: 'grid',
        startY: 35,
        styles: govStyles,
        headStyles: govHeadStyles,
        columnStyles: {
            0: { width: 44, fontStyle: 'bold', fillColor: [245, 245, 245] },
            1: { width: 47 },
            2: { width: 44, fontStyle: 'bold', fillColor: [245, 245, 245] },
            3: { width: 47 }
        },
        margin: { top: 35, left: marginX, right: marginX }
    });

    // ─── Table 2: Statutory Information & Identifiers ───────────────────────
    var statutoryDataArray = [
        ['KWSP / Employees Provident Fund (EPF) No.', emp.kwspNumber || '—'],
        ['SOCSO / PERKESO Registration No.', emp.socsoNumber || '—'],
        ['Inland Revenue Board (LHDN) Income Tax No.', emp.taxNumber || '—']
    ];

    doc.autoTable({
        head: [[
            { content: '2. STATUTORY & TAXATION IDENTIFIERS', colSpan: 2, styles: { halign: 'left', fontStyle: 'bold' } }
        ]],
        body: statutoryDataArray,
        theme: 'grid',
        startY: doc.lastAutoTable.finalY + 5.5,
        styles: govStyles,
        headStyles: govHeadStyles,
        columnStyles: {
            0: { width: 85, fontStyle: 'bold', fillColor: [245, 245, 245] },
            1: { width: 97 }
        },
        margin: { left: marginX, right: marginX }
    });

    // ─── Table 3: Banking & Payroll Details ─────────────────────────────────
    var bankingDataArray = [
        ['Designated Banking Institution', emp.bankName || '—'],
        ['Official Bank Account Number', emp.accountNumber || '—'],
        ['Account Holder Registered Name', emp.bankAccountHolderName || '—']
    ];

    doc.autoTable({
        head: [[
            { content: '3. BANKING & SALARY REMITTANCE', colSpan: 2, styles: { halign: 'left', fontStyle: 'bold' } }
        ]],
        body: bankingDataArray,
        theme: 'grid',
        startY: doc.lastAutoTable.finalY + 5.5,
        styles: govStyles,
        headStyles: govHeadStyles,
        columnStyles: {
            0: { width: 85, fontStyle: 'bold', fillColor: [245, 245, 245] },
            1: { width: 97 }
        },
        margin: { left: marginX, right: marginX }
    });

    // ─── Table 4: Asset Handover (Assigned Hardware) ─────────────────────────
    var assetRows = [];
    if (assets && assets.length > 0) {
        assets.forEach(function (a, idx) {
            assetRows.push([
                idx + 1,
                a.modelName || '—',
                a.serialNumber || '—',
                a.dateIssued || '—',
                a.remark || '—'
            ]);
        });
    } else {
        assetRows.push([{
            content: 'NO COMPANY-ISSUED HARDWARE ASSETS OFFICIALLY REGISTERED UNDER THIS RECORD',
            colSpan: 5,
            styles: { halign: 'center', fontStyle: 'italic', textColor: [60, 60, 60] }
        }]);
    }

    doc.autoTable({
        head: [
            [{ content: '4. ASSET HANDOVER & ISSUED HARDWARE', colSpan: 5, styles: { halign: 'left', fontStyle: 'bold' } }],
            ['#', 'HARDWARE MODEL / TYPE', 'SERIAL NUMBER / ASSET TAG', 'ISSUED DATE', 'CONDITION / REMARKS']
        ],
        body: assetRows,
        theme: 'grid',
        startY: doc.lastAutoTable.finalY + 5.5,
        styles: {
            fillColor: [255, 255, 255],
            textColor: [0, 0, 0],
            lineColor: [0, 0, 0],
            lineWidth: 0.2,
            font: 'helvetica',
            fontSize: 8,
            cellPadding: 2.4
        },
        headStyles: govHeadStyles,
        columnStyles: {
            0: { width: 10, halign: 'center' },
            1: { width: 48 },
            2: { width: 46 },
            3: { width: 28 },
            4: { width: 50 }
        },
        margin: { left: marginX, right: marginX, bottom: 18 }
    });

    // ─── Document Sign-off / Audit Footer ───────────────────────────────────
    var totalPages = doc.internal.getNumberOfPages();
    for (var i = 1; i <= totalPages; i++) {
        doc.setPage(i);
        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(0.3);
        doc.line(marginX, pageHeight - 12, pageWidth - marginX, pageHeight - 12);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7.5);
        doc.setTextColor(0, 0, 0);
        doc.text(
            'GOVERNMENT STATUTORY AUDIT • GLOSEV HRMS v2.0 • FOR AUTHORIZED PERSONNEL ONLY',
            marginX,
            pageHeight - 8
        );
        doc.text('PAGE ' + i + ' OF ' + totalPages, pageWidth - marginX, pageHeight - 8, { align: 'right' });
    }

    var safeName = (emp.fullName || 'Employee').replace(/[^a-zA-Z0-9]+/g, '_');
    doc.save('Glosev_Dossier_' + safeName + '_' + (emp.id || '') + '.pdf');
}
</script>
@endpush
