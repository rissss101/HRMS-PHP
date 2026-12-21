/**
 * onboarding.js
 * Glosev HRMS — Digital Onboarding Form Validation & Behavior
 */

// Task 2: Define Strict Regex Patterns
const validationRules = {
    // Contact Phone: 01 followed by 1 digit, a dash, and 7 or 8 digits (e.g., 011-1111111 or 011-11111111)
    contactPhone: /^01\d-\d{7,8}$/,
    emergencyContactPhone: /^01\d-\d{7,8}$/,

    // Account Number: 10 to 14 numeric digits
    accountNumber: /^\d{10,16}$/,

    // KWSP / EPF: Exactly 9 numeric digits
    kwspNumber: /^\d{9}$/,

    // SOCSO: 12 numeric digits (Standard MyKad format)
    socsoNumber: /^\d{12}$/,

    // LHDN: Prefix 'IG' followed by 9 to 11 numeric digits (e.g., IG845462070)
    lhdnNumber: /^IG\d{9,11}$/,
    taxNumber: /^IG\d{9,11}$/
};

/**
 * Finds the wrapper, validation icon, and error message for a given input element.
 */
function getFieldElements(input) {
    const wrapper = input.closest('.input-wrapper') || input.parentElement;
    let icon = wrapper ? wrapper.querySelector('.validation-icon, .green-tick') : null;
    
    let errorMsg = null;
    if (wrapper) {
        if (wrapper.nextElementSibling && wrapper.nextElementSibling.classList.contains('error-msg')) {
            errorMsg = wrapper.nextElementSibling;
        } else if (wrapper.parentElement) {
            errorMsg = wrapper.parentElement.querySelector('.error-msg');
        }
    }
    if (!errorMsg && input.parentElement) {
        errorMsg = input.parentElement.querySelector('.error-msg');
    }

    return { wrapper, icon, errorMsg };
}

/**
 * Mark input as valid:
 * - Green Tick: <span class="material-symbols-outlined text-green-500">check_circle</span>
 * - Hide .error-msg
 * - Remove red borders and restore standard borders
 */
function markValid(input, icon, errorMsg) {
    const isSelect = input.tagName && input.tagName.toLowerCase() === 'select';
    if (isSelect) {
        // Suppress inline checkmark on dropdowns so it doesn't collide with the arrow; rely on green border
        input.classList.remove('border-glosev-red', 'focus:ring-glosev-red', 'border-red-500');
        input.classList.add('border-emerald-500', 'focus:ring-emerald-500');
        input.style.borderColor = '#10b981';
        if (icon) {
            icon.textContent = '';
            icon.style.opacity = '0';
        }
        if (errorMsg) {
            errorMsg.classList.add('hidden');
        }
        return;
    }

    if (icon) {
        icon.textContent = 'check_circle';
        icon.className = 'validation-icon material-symbols-outlined text-green-500 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none';
        icon.style.opacity = '1';
    }
    if (errorMsg) {
        errorMsg.classList.add('hidden');
    }
    input.classList.remove('border-glosev-red', 'focus:ring-glosev-red', 'border-red-500');
    input.style.borderColor = '';
}

/**
 * Mark input as invalid:
 * - Red Cross: <span class="material-symbols-outlined text-glosev-red">cancel</span>
 * - Unhide .error-msg
 * - Change input border to red (border-glosev-red focus:ring-glosev-red)
 */
function markInvalid(input, icon, errorMsg) {
    const isSelect = input.tagName && input.tagName.toLowerCase() === 'select';
    if (isSelect) {
        input.classList.remove('border-emerald-500', 'focus:ring-emerald-500');
        input.classList.add('border-glosev-red', 'focus:ring-glosev-red');
        input.style.borderColor = '#b7131a';
        if (icon) {
            icon.textContent = '';
            icon.style.opacity = '0';
        }
        if (errorMsg) {
            errorMsg.classList.remove('hidden');
        }
        return;
    }

    if (icon) {
        icon.textContent = 'cancel';
        icon.className = 'validation-icon material-symbols-outlined text-glosev-red absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none';
        icon.style.opacity = '1';
    }
    if (errorMsg) {
        errorMsg.classList.remove('hidden');
    }
    input.classList.add('border-glosev-red', 'focus:ring-glosev-red');
    input.classList.remove('border-red-500');
    input.style.borderColor = '#b7131a';
}

/**
 * Reset/clear validation state on an input.
 */
function resetValidation(input, icon, errorMsg) {
    const isSelect = input.tagName && input.tagName.toLowerCase() === 'select';
    if (isSelect) {
        input.classList.remove('border-emerald-500', 'focus:ring-emerald-500', 'border-glosev-red', 'focus:ring-glosev-red');
        input.style.borderColor = '';
        if (icon) {
            icon.textContent = '';
            icon.style.opacity = '0';
        }
        if (errorMsg) {
            errorMsg.classList.add('hidden');
        }
        return;
    }

    if (icon) {
        icon.textContent = '';
        icon.className = 'validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none';
        icon.style.opacity = '0';
    }
    if (errorMsg) {
        errorMsg.classList.add('hidden');
    }
    input.classList.remove('border-glosev-red', 'focus:ring-glosev-red', 'border-red-500');
    input.style.borderColor = '';
}

/**
 * Task 3 & Task 4: Validate an input according to strict rules.
 */
function validateInput(input) {
    const { wrapper, icon, errorMsg } = getFieldElements(input);
    const val = input.value.trim();
    const rule = validationRules[input.id] || validationRules[input.name];
    
    // Check if optional field (KWSP, SOCSO, LHDN)
    const isOptional = !input.hasAttribute('required') || 
                       ['kwspNumber', 'socsoNumber', 'lhdnNumber', 'taxNumber'].includes(input.id) || 
                       ['kwspNumber', 'socsoNumber', 'lhdnNumber', 'taxNumber'].includes(input.name);

    // Task 4: Handle Optional Fields Correctly
    // If the user leaves them completely blank (value === ""), clear icons and hide error, NOT show a red X.
    if (val === "" && isOptional) {
        resetValidation(input, icon, errorMsg);
        return true;
    }

    if (rule) {
        // If empty and required
        if (val === "") {
            markInvalid(input, icon, errorMsg);
            return false;
        }

        const isValid = rule.test(val);
        if (isValid) {
            markValid(input, icon, errorMsg);
            return true;
        } else {
            markInvalid(input, icon, errorMsg);
            return false;
        }
    } else {
        // Standard text field (e.g., Name, Bank)
        if (val !== '' && input.checkValidity()) {
            markValid(input, icon, errorMsg);
            return true;
        } else {
            if (input.hasAttribute('required')) {
                resetValidation(input, icon, errorMsg);
                return false;
            } else {
                resetValidation(input, icon, errorMsg);
                return true;
            }
        }
    }
}

/**
 * Dynamic Asset Rows
 */
function addAssetRow() {
    const container = document.getElementById('assetContainer');
    if (!container) return;
    const rowHTML = `
        <div class="asset-row grid grid-cols-1 md:grid-cols-3 gap-4 p-3 bg-surface-container-lowest border border-outline-variant rounded-md relative pt-6 md:pt-3">
            <div class="flex flex-col gap-xs">
                <label class="glosev-label">Model Name</label>
                <div class="relative input-wrapper">
                    <input name="model_name[]" type="text" placeholder="e.g. Dell Latitude 5420" class="glosev-input appearance-none pr-10" />
                    <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                </div>
            </div>
            <div class="flex flex-col gap-xs">
                <label class="glosev-label">Serial Number</label>
                <div class="relative input-wrapper">
                    <input name="serial_number[]" type="text" placeholder="e.g. SN-8927401" class="glosev-input appearance-none pr-10" />
                    <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                </div>
            </div>
            <div class="flex flex-col gap-xs">
                <label class="glosev-label">Remark</label>
                <div class="relative input-wrapper">
                    <input name="remark[]" type="text" placeholder="e.g. Brand new with charger" class="glosev-input appearance-none pr-10" />
                    <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                </div>
            </div>
            <button type="button" onclick="this.closest('.asset-row').remove()" title="Remove Asset" class="absolute right-2 top-2 text-error hover:bg-error-container rounded-full w-6 h-6 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-[16px]">close</span>
            </button>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', rowHTML);
    const newRow = container.lastElementChild;
    if (newRow) {
        newRow.querySelectorAll('.glosev-input').forEach(input => {
            input.addEventListener('blur', () => validateInput(input));
            input.addEventListener('input', () => {
                const { icon } = getFieldElements(input);
                if (icon && (icon.textContent === 'cancel' || icon.textContent === 'check_circle' || input.value.trim() !== '')) {
                    validateInput(input);
                }
            });
        });
    }
}
window.addAssetRow = addAssetRow;

function validateAssetHandout(e) {
    return true;
}
window.validateAssetHandout = validateAssetHandout;

// Initialization on DOMContentLoaded
document.addEventListener("DOMContentLoaded", () => {
    // Auto-dismiss toast notification if present
    const toast = document.getElementById('onboardingToast');
    if (toast) {
        setTimeout(() => toast.classList.add('toast-hidden'), 6000);
    }

    // Dynamic 'OTHER' Bank Name Toggle
    const bankDropdown = document.getElementById('bankName'); 
    const customWrapper = document.getElementById('customBankWrapper');
    const customInput = document.getElementById('customBankName');

    if (bankDropdown && customWrapper && customInput) {
        bankDropdown.addEventListener('change', function() {
            if (this.value === 'OTHER') {
                // Reveal the input and make it strictly required
                customWrapper.style.display = 'block';
                customInput.setAttribute('required', 'true');
                customInput.focus();
            } else {
                // Hide the input, remove requirement, and clear its value
                customWrapper.style.display = 'none';
                customInput.removeAttribute('required');
                customInput.value = '';
            }
        });

        // Trigger once on page load in case "OTHER" was pre-selected (e.g. form validation failure reload)
        bankDropdown.dispatchEvent(new Event('change'));
    } else {
        console.error("Bank dropdown or custom wrapper elements not found in the DOM.");
    }

    // Attach listeners to input fields
    const inputs = document.querySelectorAll('.validate-blur, .glosev-input');
    inputs.forEach(input => {
        // Skip file inputs and submit buttons
        if (input.type === 'file' || input.type === 'submit' || input.type === 'hidden') return;

        // Skip adding duplicate validation icon for select elements
        if (input.tagName && input.tagName.toLowerCase() === 'select') {
            input.addEventListener('change', () => validateInput(input));
            input.addEventListener('blur', () => validateInput(input));
            return;
        }

        // Ensure icon placeholder exists
        const wrapper = input.closest('.input-wrapper') || input.parentElement;
        if (wrapper && !wrapper.querySelector('.validation-icon')) {
            wrapper.classList.add('relative');
            const icon = document.createElement('span');
            icon.className = 'validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none';
            wrapper.appendChild(icon);
        }

        // Task 3: blur event listener
        input.addEventListener('blur', () => {
            validateInput(input);
        });

        // Input event listener for real-time responsiveness
        input.addEventListener('input', () => {
            const { icon } = getFieldElements(input);
            // Revalidate on typing if previously evaluated or if user has typed
            if (icon && (icon.textContent === 'cancel' || icon.textContent === 'check_circle' || input.value.trim() !== '')) {
                validateInput(input);
            }
        });

        input.addEventListener('change', () => {
            validateInput(input);
        });
    });

    // Form submission validation guard
    const form = document.getElementById('onboardingForm');
    if (form) {
        // Live dismissals of inline error containers
        const icField = document.getElementById('ic_file') || document.getElementById('icPassport');
        if (icField) {
            icField.addEventListener('change', () => {
                const err = document.getElementById('ic-error');
                if (err && icField.files && icField.files.length > 0) err.classList.add('hidden');
            });
        }

        const cvField = document.getElementById('cv_file') || document.getElementById('cvUpload');
        if (cvField) {
            cvField.addEventListener('change', () => {
                const err = document.getElementById('cv-error');
                if (err && cvField.files && cvField.files.length > 0) err.classList.add('hidden');
            });
        }

        const hideAssetErrorOnValid = () => {
            const m = document.querySelector('input[name="model_name[]"]');
            const s = document.querySelector('input[name="serial_number[]"]');
            const err = document.getElementById('asset-error');
            if (err && m && m.value.trim() !== '' && s && s.value.trim() !== '') {
                err.classList.add('hidden');
            }
        };

        document.addEventListener('input', (evt) => {
            if (evt.target && (evt.target.name === 'model_name[]' || evt.target.name === 'serial_number[]')) {
                hideAssetErrorOnValid();
            }
        });

        form.addEventListener('submit', function (e) {
            let hasError = false;
            let firstInvalid = null;

            // 1. Dynamic Inline Error Containers (Docs & Assets)
            const icError = document.getElementById('ic-error');
            const cvError = document.getElementById('cv-error');
            const assetError = document.getElementById('asset-error');

            const icInput = document.getElementById('ic_file') || document.getElementById('icPassport');
            if (icInput && (!icInput.files || icInput.files.length === 0)) {
                if (icError) icError.classList.remove('hidden');
                hasError = true;
                if (!firstInvalid) firstInvalid = icInput;
            } else if (icError) {
                icError.classList.add('hidden');
            }

            const cvInput = document.getElementById('cv_file') || document.getElementById('cvUpload');
            if (cvInput && (!cvInput.files || cvInput.files.length === 0)) {
                if (cvError) cvError.classList.remove('hidden');
                hasError = true;
                if (!firstInvalid) firstInvalid = cvInput;
            } else if (cvError) {
                cvError.classList.add('hidden');
            }

            // Asset Handover is non-blocking (optional during onboarding)
            if (assetError) {
                assetError.classList.add('hidden');
            }

            // 2. Standard field validations
            inputs.forEach(input => {
                if (input.type === 'file' || input.type === 'submit' || input.type === 'hidden') return;
                const rule = validationRules[input.id] || validationRules[input.name];
                const isOptional = !input.hasAttribute('required') || 
                                   ['kwspNumber', 'socsoNumber', 'lhdnNumber', 'taxNumber'].includes(input.id) || 
                                   ['kwspNumber', 'socsoNumber', 'lhdnNumber', 'taxNumber'].includes(input.name);
                const val = input.value.trim();

                if (rule) {
                    if (val === "" && isOptional) {
                        // Optional and empty: valid
                    } else if (!rule.test(val)) {
                        hasError = true;
                        validateInput(input);
                        if (!firstInvalid) firstInvalid = input;
                    }
                } else if (input.hasAttribute('required') && (val === "" || !input.checkValidity())) {
                    hasError = true;
                    if (!firstInvalid) firstInvalid = input;
                }
            });

            // Custom Bank Name validation if 'OTHER' selected
            const customBankInput = document.getElementById('customBankName');
            if (customBankInput && customBankInput.hasAttribute('required') && customBankInput.value.trim() === '') {
                hasError = true;
                if (!firstInvalid) firstInvalid = customBankInput;
            }

            if (hasError) {
                e.preventDefault();
                if (firstInvalid) {
                    firstInvalid.focus();
                }
                return false;
            }

            const btn = document.getElementById('onboardSubmitBtn');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                btn.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span>&nbsp;Saving&hellip;';
            }
        });
    }
});
