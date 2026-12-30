{{-- Replaces: hrms-java/HRMS/web/admin/upload_payslips.jsp (web/upload_payslips.jsp only redirected here) --}}
@extends('layouts.admin')

@push('head')
<style>
    /* Compatibility for payroll.js label styling */
    .text-secondary { color: #6b7280; }
</style>
@endpush

@section('content')
@php
    $toastMsg = $error ?? $message;
    $isError = $error !== null;
@endphp
@if ($toastMsg !== null)
<div id="payrollToast" role="alert" aria-live="assertive"
     class="toast-animate fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium max-w-sm
            {{ $isError ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}">
    <span class="material-symbols-outlined icon-filled text-base flex-shrink-0">
        {{ $isError ? 'error' : 'check_circle' }}
    </span>
    <span class="flex-1">{{ $toastMsg }}</span>
    <button type="button" onclick="document.getElementById('payrollToast').remove()"
            aria-label="Dismiss notification"
            class="hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif

<div id="uploadPayslipMain">
        <!-- Page Sub-Header / Breadcrumb -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1">Payroll Distribution</p>
                <h1 class="text-xl font-bold text-gray-900 tracking-tight leading-tight">
                    Upload Payslips &amp; EA Forms
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Distribute monthly payslips and annual EA tax forms in bulk to employees.
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if (! $isSuperAdmin)
                <button type="button"
                        onclick="openSingleUploadModal()"
                        id="btnOpenSingleUpload"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-primary hover:bg-red-700 text-white rounded-xl text-xs font-semibold shadow-sm transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[16px]">upload_file</span>
                    Single Employee Upload
                </button>
                @endif
                <a href="{{ route('admin.dashboard') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white border border-gray-200 hover:border-gray-300 hover:bg-gray-50 rounded-xl text-xs font-semibold text-gray-700 shadow-sm transition-colors no-underline">
                    <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                    Back to Dashboard
                </a>
            </div>
        </div>

        @if ($isSuperAdmin)
        <!-- Read-Only Notice for Superadmin -->
        <div class="mb-6 p-4 rounded-xl bg-amber-50 border border-amber-200 flex items-center gap-3 text-amber-800 text-xs font-semibold shadow-sm">
            <span class="material-symbols-outlined text-[20px] text-amber-600">visibility</span>
            <div>
                <p class="font-bold text-amber-900">Read-Only Mode &mdash; Superadmin View</p>
                <p class="font-normal text-amber-700 mt-0.5">Uploading and distributing employee payslips is exclusively assigned to HR Admin. Superadmins have audit and view access only.</p>
            </div>
        </div>
        @endif

        <!-- ═══════════════════════════════════════════════════════════════════
             Bulk Distribution Card & Form
             ═══════════════════════════════════════════════════════════════════ -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden flex flex-col mb-6">
            <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/50 flex justify-between items-center">
                <div>
                    <h2 class="text-sm font-bold text-gray-900">Bulk Payroll Distribution</h2>
                    <p class="text-xs text-gray-400 mt-0.5">Select employees and attach individual PDF documents to distribute in bulk.</p>
                </div>
                <div class="w-9 h-9 rounded-lg bg-red-50 flex items-center justify-center flex-shrink-0 border border-red-100">
                    <span class="material-symbols-outlined icon-filled text-primary text-xl">upload_file</span>
                </div>
            </div>

            <form action="{{ url('/UploadPayslips') }}" method="POST" enctype="multipart/form-data" id="payrollForm">
                @csrf
                
                <!-- Global Controls: Document Type, Period Month, Period Year -->
                <div class="p-5 border-b border-gray-100 bg-white flex flex-wrap items-center gap-5">
                    <div class="flex flex-col gap-1.5 min-w-[200px]">
                        <label for="documentTypeSelect" class="text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            Document Type <span class="text-primary">*</span>
                        </label>
                        <select id="documentTypeSelect" name="document_type" required
                                class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                            <option value="PAYSLIP" selected>Payslip</option>
                            <option value="EAFORM">EA Form</option>
                        </select>
                    </div>

                    <div class="flex flex-col gap-1.5 min-w-[180px]" id="monthSelectWrapper">
                        <label for="periodMonthSelect" class="text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            Period Month <span class="text-primary">*</span>
                        </label>
                        <select id="periodMonthSelect" name="period_month" required
                                class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                            <option value="January">January</option>
                            <option value="February">February</option>
                            <option value="March">March</option>
                            <option value="April">April</option>
                            <option value="May">May</option>
                            <option value="June">June</option>
                            <option value="July">July</option>
                            <option value="August" selected>August</option>
                            <option value="September">September</option>
                            <option value="October">October</option>
                            <option value="November">November</option>
                            <option value="December">December</option>
                        </select>
                    </div>

                    <div class="flex flex-col gap-1.5 min-w-[140px]">
                        <label for="periodYearInput" class="text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            Period Year <span class="text-primary">*</span>
                        </label>
                        <input id="periodYearInput" name="period_year" type="number" min="2000" max="2099" value="2026" required
                               class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all" />
                    </div>
                </div>

                <!-- Employee Roster Table -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left m-cards" id="rosterTable">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-100">
                                <th class="px-5 py-3.5 w-16 text-center">
                                    <input id="selectAllEmployees" class="w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary cursor-pointer" type="checkbox" title="Select All" />
                                </th>
                                <th class="px-5 py-3.5 text-xs font-semibold text-gray-400 uppercase tracking-wide">Employee Name</th>
                                <th class="px-5 py-3.5 text-xs font-semibold text-gray-400 uppercase tracking-wide">
                                    <div class="flex items-center gap-2">
                                        <span>Department:</span>
                                        <select id="deptFilter" class="bg-white border border-gray-200 rounded-lg px-2 py-1 text-xs font-semibold text-gray-700 outline-none focus:border-primary focus:ring-1 focus:ring-primary cursor-pointer uppercase">
                                            <option value="All">All</option>
                                            <option value="HR">HR</option>
                                            <option value="Management">Management</option>
                                            <option value="Technical">Technical</option>
                                            <option value="Sales">Sales</option>
                                            <option value="Finance">Finance</option>
                                            <option value="Administration">Administration</option>
                                        </select>
                                    </div>
                                </th>
                                <th class="px-5 py-3.5 text-xs font-semibold text-gray-400 uppercase tracking-wide" data-m="stack">File Upload</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($employees as $emp)
                                        <tr class="employee-row hover:bg-slate-50 transition-colors" data-dept="{{ $emp->department_name ?: 'General' }}">
                                            <td class="px-5 py-3.5 text-center">
                                                <input class="employee-checkbox w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary cursor-pointer"
                                                       type="checkbox"
                                                       name="selectedEmployees[]"
                                                       value="{{ $emp->id }}"
                                                       data-emp-id="{{ $emp->id }}" />
                                            </td>
                                            <td class="px-5 py-3.5 text-sm font-semibold text-gray-900 employee-name">
                                                {{ $emp->full_name }}
                                            </td>
                                            <td class="px-5 py-3.5">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 border border-gray-200">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-primary mr-1.5"></span>
                                                    {{ $emp->department_name ?: 'General' }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-3.5">
                                                <div class="flex items-center gap-3">
                                                    <input type="file"
                                                           id="file_{{ $emp->id }}"
                                                           name="file_{{ $emp->id }}"
                                                           accept=".pdf"
                                                           class="hidden employee-file-input"
                                                           data-emp-id="{{ $emp->id }}" />
                                                    <button type="button"
                                                            class="choose-file-btn px-3 py-1.5 border border-gray-200 rounded-lg text-gray-600 hover:text-primary hover:border-primary hover:bg-red-50 transition-colors flex items-center gap-1.5 text-xs font-medium cursor-pointer shadow-sm"
                                                            data-target="file_{{ $emp->id }}">
                                                        <span class="material-symbols-outlined text-[16px]">attach_file</span> Choose File
                                                    </button>
                                                    <span id="label_file_{{ $emp->id }}" class="file-name-label text-xs text-secondary truncate max-w-xs font-medium">
                                                        No file chosen
                                                    </span>
                                                </div>
                                                <p class="text-[11px] text-gray-400 mt-1 flex items-center gap-1">
                                                    <span class="material-symbols-outlined text-[13px]">info</span> Will overwrite existing file if one exists.
                                                </p>
                                            </td>
                                        </tr>
                                    @empty
                                    <tr>
                                        <td colspan="4" class="py-12 text-center text-sm text-gray-400">
                                            No active employees found in roster.
                                        </td>
                                    </tr>
                                @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Submit Button -->
                <div class="px-5 py-4 bg-gray-50/50 flex justify-end border-t border-gray-100">
                    @if (! $isSuperAdmin)
                    <button type="submit" id="payrollSubmitBtn"
                            class="bg-primary hover:bg-red-700 text-white flex items-center gap-2 px-5 py-2.5 font-semibold text-sm rounded-xl shadow-sm transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[18px]">cloud_upload</span>
                        Upload All Selected
                    </button>
                    @else
                    <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold text-gray-500 bg-gray-100 border border-gray-200">
                        <span class="material-symbols-outlined text-[15px]">lock</span>
                        Upload disabled for Superadmin (Read-Only)
                    </span>
                    @endif
                </div>
            </form>
        </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════
     SINGLE EMPLOYEE UPLOAD MODAL
═══════════════════════════════════════════════════════════════════════════ -->
@if (! $isSuperAdmin)
<div id="singleUploadModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="singleModalTitle">
    <div class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm transition-opacity" onclick="closeSingleUploadModal()"></div>
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden transform transition-all">
            
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-primary/10 flex items-center justify-center text-primary">
                        <span class="material-symbols-outlined text-[20px]">upload_file</span>
                    </div>
                    <div>
                        <h3 id="singleModalTitle" class="text-base font-bold text-gray-900">Single Employee Upload</h3>
                        <p class="text-xs text-gray-500">Upload a single payslip or EA tax form</p>
                    </div>
                </div>
                <button type="button" onclick="closeSingleUploadModal()" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-lg hover:bg-gray-100 transition-colors">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>

            <form id="singleForm" action="{{ url('/UploadPayslips') }}" method="POST" enctype="multipart/form-data" class="p-6 flex flex-col gap-4">
                @csrf
                
                <div class="flex flex-col gap-1.5">
                    <label for="singleTargetUser" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                        Recipient Employee <span class="text-primary">*</span>
                    </label>
                    <select id="singleTargetUser" name="targetUserId" required
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                        <option value="" disabled selected>Select employee…</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->department_name ?: 'General' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="singleDocType" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                            Document Type <span class="text-primary">*</span>
                        </label>
                        <select id="singleDocType" name="document_type" required onchange="toggleSingleMonth(this.value)"
                                class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                            <option value="PAYSLIP" selected>Payslip</option>
                            <option value="EAFORM">EA Form</option>
                        </select>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="singlePeriodYear" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                            Period Year <span class="text-primary">*</span>
                        </label>
                        <input id="singlePeriodYear" name="period_year" type="number" min="2000" max="2099" value="2026" required
                               class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all" />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5" id="singleMonthWrapper">
                    <label for="singlePeriodMonth" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                        Period Month <span class="text-primary">*</span>
                    </label>
                    <select id="singlePeriodMonth" name="period_month" required
                            class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all cursor-pointer">
                        <option value="January">January</option>
                        <option value="February">February</option>
                        <option value="March">March</option>
                        <option value="April">April</option>
                        <option value="May">May</option>
                        <option value="June">June</option>
                        <option value="July">July</option>
                        <option value="August">August</option>
                        <option value="September">September</option>
                        <option value="October" selected>October</option>
                        <option value="November">November</option>
                        <option value="December">December</option>
                    </select>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                        Document File (PDF) <span class="text-primary">*</span>
                    </label>
                    <div id="singleDropzone"
                         onclick="document.getElementById('singleFile').click()"
                         class="border-2 border-dashed border-gray-300 hover:border-primary/60 bg-gray-50/50 hover:bg-red-50/20 rounded-xl p-5 text-center cursor-pointer transition-all">
                        <span class="material-symbols-outlined text-[36px] text-gray-400 mb-1 block">upload_file</span>
                        <p id="singleFileLabel" class="text-xs font-semibold text-gray-700">Click to choose PDF or drag &amp; drop</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">PDF documents only &bull; max 25 MB</p>
                        <input type="file" id="singleFile" name="payslipFile" accept=".pdf" required class="hidden" onchange="handleSingleFileSelect(this)" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100 mt-1">
                    <button type="button" onclick="closeSingleUploadModal()"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl transition-colors cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" id="singleSubmitBtn"
                            class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl text-xs font-bold bg-primary text-white hover:bg-red-700 shadow-sm transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[16px]">cloud_upload</span>
                        <span>Upload Document</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('assets/js/payroll.js') }}"></script>
<script>
    function openSingleUploadModal(empId) {
        const modal = document.getElementById('singleUploadModal');
        if (!modal) return;
        if (empId) {
            const sel = document.getElementById('singleTargetUser');
            if (sel) sel.value = empId;
        }
        modal.classList.remove('hidden');
    }

    function closeSingleUploadModal() {
        const modal = document.getElementById('singleUploadModal');
        if (!modal) return;
        modal.classList.add('hidden');
    }

    function toggleSingleMonth(docType) {
        const wrapper = document.getElementById('singleMonthWrapper');
        const select = document.getElementById('singlePeriodMonth');
        if (!wrapper || !select) return;
        if (docType === 'EAFORM') {
            wrapper.classList.add('opacity-40', 'pointer-events-none');
            select.removeAttribute('required');
        } else {
            wrapper.classList.remove('opacity-40', 'pointer-events-none');
            select.setAttribute('required', 'required');
        }
    }

    function handleSingleFileSelect(input) {
        const label = document.getElementById('singleFileLabel');
        if (!label) return;
        if (input.files && input.files.length > 0) {
            label.textContent = input.files[0].name;
            label.classList.add('text-primary');
        } else {
            label.textContent = 'Click to choose PDF or drag & drop';
            label.classList.remove('text-primary');
        }
    }

    const singleForm = document.getElementById('singleForm');
    if (singleForm) {
        singleForm.addEventListener('submit', function () {
            const btn = document.getElementById('singleSubmitBtn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                btn.innerHTML = '<span class="material-symbols-outlined text-[16px] animate-spin">progress_activity</span> Uploading...';
            }
        });
    }
</script>
@endpush
