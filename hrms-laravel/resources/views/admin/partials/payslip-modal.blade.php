{{-- Single payslip / EA form upload (HR Admin), as in web/admin/dashboard.jsp. Moved to the Users page on request (2026-12-22).
     Needs $employees (id, full_name, dept_name). Posts to /UploadPayslips (module 13); the result comes back to the Users page. --}}
<div id="uploadPayslipModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="uploadModalTitle">
    <div class="fixed inset-0 bg-gray-900/50 transition-opacity" onclick="closeUploadPayslipModal()"></div>

    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-lg rounded-xl bg-white shadow-xl border border-gray-200 overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <div>
                    <h3 id="uploadModalTitle" class="text-base font-semibold text-gray-900">Upload Payroll Document</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Send a payslip or EA form to one employee</p>
                </div>
                <button type="button" onclick="closeUploadPayslipModal()" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 cursor-pointer" aria-label="Close">
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>

            <form id="singlePayslipForm" action="{{ url('/UploadPayslips') }}" method="POST" enctype="multipart/form-data" class="p-6 flex flex-col gap-4">
                @csrf
                <input type="hidden" name="redirect" value="users" />

                <div class="flex flex-col gap-1.5">
                    <label for="modalTargetUser" class="text-sm font-medium text-gray-700">Employee <span class="text-primary">*</span></label>
                    <select id="modalTargetUser" name="targetUserId" required class="adm-input cursor-pointer">
                        <option value="" disabled selected>Select employee…</option>
                        @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->full_name ?? 'ID #'.$emp->id }} ({{ $emp->dept_name ?? 'General' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="modalDocType" class="text-sm font-medium text-gray-700">Document type <span class="text-primary">*</span></label>
                        <select id="modalDocType" name="document_type" required onchange="toggleModalMonth(this.value)" class="adm-input cursor-pointer">
                            <option value="PAYSLIP" selected>Payslip</option>
                            <option value="EAFORM">EA Form</option>
                        </select>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="modalPeriodYear" class="text-sm font-medium text-gray-700">Year <span class="text-primary">*</span></label>
                        <input id="modalPeriodYear" name="period_year" type="number" min="2000" max="2099" value="2026" required class="adm-input" />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5" id="modalMonthWrapper">
                    <label for="modalPeriodMonth" class="text-sm font-medium text-gray-700">Month <span class="text-primary">*</span></label>
                    <select id="modalPeriodMonth" name="period_month" required class="adm-input cursor-pointer">
                        @foreach (['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as $month)
                        <option value="{{ $month }}" {{ $month === 'October' ? 'selected' : '' }}>{{ $month }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-medium text-gray-700">PDF file <span class="text-primary">*</span></span>
                    <div id="modalDropzone" onclick="document.getElementById('modalPayslipFile').click()"
                         class="border-2 border-dashed border-gray-300 hover:border-primary/60 rounded-lg p-5 text-center cursor-pointer transition-colors">
                        <span class="material-symbols-outlined text-[32px] text-gray-400">upload_file</span>
                        <p id="modalFileNameLabel" class="text-sm font-medium text-gray-700 mt-1">Click to choose a PDF</p>
                        <p class="text-xs text-gray-500 mt-0.5">PDF only, up to 25 MB</p>
                        <input type="file" id="modalPayslipFile" name="payslipFile" accept=".pdf" required class="hidden" onchange="handleModalFileSelect(this)" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeUploadPayslipModal()" class="adm-btn adm-btn-ghost">Cancel</button>
                    <button type="submit" id="modalSubmitBtn" class="adm-btn adm-btn-primary">
                        <span class="material-symbols-outlined text-[18px]">cloud_upload</span>
                        <span>Upload Document</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function openUploadPayslipModal(empId) {
        var modal = document.getElementById('uploadPayslipModal');
        if (!modal) return;
        if (empId) document.getElementById('modalTargetUser').value = empId;
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }
    function closeUploadPayslipModal() {
        var modal = document.getElementById('uploadPayslipModal');
        if (!modal) return;
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }
    function toggleModalMonth(docType) {
        var wrapper = document.getElementById('modalMonthWrapper'), select = document.getElementById('modalPeriodMonth');
        var ea = docType === 'EAFORM';
        wrapper.classList.toggle('opacity-40', ea);
        wrapper.classList.toggle('pointer-events-none', ea);
        if (ea) select.removeAttribute('required'); else select.setAttribute('required', 'required');
    }
    function handleModalFileSelect(input) {
        var label = document.getElementById('modalFileNameLabel');
        var has = input.files && input.files.length > 0;
        label.textContent = has ? input.files[0].name : 'Click to choose a PDF';
        label.classList.toggle('text-primary', has);
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeUploadPayslipModal(); });
    document.getElementById('singlePayslipForm').addEventListener('submit', function () {
        var btn = document.getElementById('modalSubmitBtn');
        btn.disabled = true;
        btn.classList.add('opacity-60', 'cursor-not-allowed');
        btn.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span> Uploading...';
    });
</script>
