/**
 * ============================================================================
 * payroll.js — Frontend Logic for Glosev HRMS Payroll Module
 * Strictly External JavaScript File
 *
 * Responsibilities:
 *   1. Department Filter: Live filtering of employee rows by department.
 *   2. File Chooser Proxy: Button clicks trigger hidden file input & live filename update.
 *   3. Auto-Select Row: Auto-checks row checkbox when a file is chosen.
 *   4. Select All Checkbox: Selects all visible employees in the roster.
 *   5. Document Type Toggle: Hides/disables period month when EA Form is chosen.
 *   6. Strict Form Validation:
 *      - Ensures at least one employee is selected.
 *      - Ensures every selected employee has an attached file.
 * ============================================================================
 */

'use strict';

document.addEventListener('DOMContentLoaded', function () {
    initDepartmentFilter();
    initFileUploadProxies();
    initSelectAllEmployees();
    initDocumentTypeToggle();
    initPayrollFormValidation();
});

/**
 * 1. Department Filtering Logic:
 *    Listens for changes on #deptFilter.
 *    Loops through all .employee-row elements and hides rows that don't match.
 */
function initDepartmentFilter() {
    const deptFilter = document.getElementById('deptFilter');
    if (!deptFilter) return;

    deptFilter.addEventListener('change', function () {
        const selectedDept = (this.value || '').trim().toLowerCase();
        const rows = document.querySelectorAll('.employee-row');

        rows.forEach(row => {
            const rowDept = (row.dataset.dept || '').trim().toLowerCase();
            if (selectedDept === 'all' || rowDept === selectedDept) {
                row.classList.remove('hidden');
            } else {
                row.classList.add('hidden');
            }
        });

        // Uncheck the master Select All box if rows are hidden
        const selectAllCheckbox = document.getElementById('selectAllEmployees');
        if (selectAllCheckbox) {
            selectAllCheckbox.checked = false;
        }
    });
}

/**
 * 2. File Button Chooser Proxy & Live Filename Update:
 *    Button triggers file input, filename is displayed, and row is auto-checked.
 */
function initFileUploadProxies() {
    // Proxy button click to hidden file input
    document.querySelectorAll('.choose-file-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = this.dataset.target;
            const fileInput = document.getElementById(targetId);
            if (fileInput) {
                fileInput.click();
            }
        });
    });

    // File input changes update label and automatically checks the employee row
    document.querySelectorAll('.employee-file-input').forEach(input => {
        input.addEventListener('change', function () {
            const empId = this.dataset.empId;
            const label = document.getElementById('label_file_' + empId);
            const checkbox = document.querySelector('input.employee-checkbox[value="' + empId + '"]');

            if (this.files && this.files.length > 0) {
                const fileName = this.files[0].name;
                if (label) {
                    label.textContent = fileName;
                    label.classList.remove('text-secondary');
                    label.classList.add('text-primary', 'font-semibold');
                }
                if (checkbox) {
                    checkbox.checked = true;
                }
            } else {
                if (label) {
                    label.textContent = 'No file chosen';
                    label.classList.remove('text-primary', 'font-semibold');
                    label.classList.add('text-secondary');
                }
            }
        });
    });
}

/**
 * 3. Master "Select All" Checkbox Handler:
 *    Only checks visible employee rows (respecting active department filter).
 */
function initSelectAllEmployees() {
    const selectAllCheckbox = document.getElementById('selectAllEmployees');
    if (!selectAllCheckbox) return;

    selectAllCheckbox.addEventListener('change', function () {
        const isChecked = this.checked;
        document.querySelectorAll('.employee-row').forEach(row => {
            if (!row.classList.contains('hidden')) {
                const cb = row.querySelector('input.employee-checkbox');
                if (cb) {
                    cb.checked = isChecked;
                }
            }
        });
    });
}

/**
 * 4. Document Type Dropdown Toggle:
 *    Hides/disables period month when "EAFORM" is selected.
 */
function initDocumentTypeToggle() {
    const docTypeSelect = document.getElementById('documentTypeSelect');
    const monthWrapper = document.getElementById('monthSelectWrapper');
    if (!docTypeSelect || !monthWrapper) return;

    docTypeSelect.addEventListener('change', function () {
        if (this.value === 'EAFORM') {
            monthWrapper.classList.add('opacity-40', 'pointer-events-none');
        } else {
            monthWrapper.classList.remove('opacity-40', 'pointer-events-none');
        }
    });
}

/**
 * 5. Strict Form Validation:
 *    - At least one employee checkbox must be selected.
 *    - Every selected employee MUST have an attached file.
 */
function initPayrollFormValidation() {
    const form = document.getElementById('payrollForm');
    if (!form) return;

    form.addEventListener('submit', function (e) {
        // Named with [] so PHP receives every ticked employee (B93); Java read the repeated name as a list.
        const checkedBoxes = document.querySelectorAll('input[name="selectedEmployees[]"]:checked');

        // Rule 1: Check if at least one employee is selected
        if (checkedBoxes.length === 0) {
            e.preventDefault();
            alert('Please select at least one employee.');
            return false;
        }

        // Rule 2: Verify every checked row has a file attached
        for (let i = 0; i < checkedBoxes.length; i++) {
            const checkbox = checkedBoxes[i];
            const empId = checkbox.value;
            const fileInput = document.querySelector('input[name="file_' + empId + '"]');

            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                e.preventDefault();
                const row = checkbox.closest('tr');
                const empName = row ? (row.querySelector('.employee-name')?.textContent.trim() || 'ID #' + empId) : 'ID #' + empId;
                alert('Please attach a document for selected employee: ' + empName);
                if (row) {
                    const chooseBtn = row.querySelector('.choose-file-btn');
                    if (chooseBtn) chooseBtn.focus();
                }
                return false;
            }
        }

        // Submit guard & spinner feedback
        const submitBtn = document.getElementById('payrollSubmitBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-60', 'cursor-not-allowed');
            submitBtn.innerHTML = '<span class="material-symbols-outlined text-[20px] animate-spin">progress_activity</span>&nbsp;Uploading...';
        }

        return true;
    });
}
