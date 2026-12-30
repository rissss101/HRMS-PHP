{{-- Replaces: hrms-java/HRMS/web/onboarding/onboarding.jsp --}}
@php
    $errorText = match ($errorMsg) {
        'MissingCustomBank' => 'Please specify your custom bank name.',
        'InvalidBankAccountFormat' => 'Invalid format: Account number must contain only numbers (10-16 digits).',
        default => $errorMsg,
    };
    $toastMsg = $errorText ?? $successMsg;
    $toastBg = $errorText !== null
        ? 'bg-error-container border-outline-variant text-on-error-container'
        : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed';
    $toastIcon = $errorText !== null ? 'error' : 'check_circle';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Welcome to Glosev HRMS &mdash; Complete Your Profile</title>
    <meta name="description" content="Complete your new hire onboarding profile for Glosev HRMS." />

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" />

    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script src="{{ asset('assets/js/tailwind-config.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}" />
    <style>
        select.glosev-input, select.appearance-none {
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            appearance: none !important;
            background-image: none !important;
        }
    </style>
    {{-- Phone layout only (everything in it is inside a max-width: 767px media query) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
    @include('partials.session-guard')
</head>

<body class="bg-surface-container-low text-on-surface font-body-lg antialiased min-h-screen flex items-center justify-center p-md">

<!-- Toast Notification -->
@if ($toastMsg !== null)
<div id="onboardingToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border text-body-md font-semibold
            max-w-sm w-[calc(100%-2rem)] {{ $toastBg }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $toastIcon }}</span>
    <span class="flex-1">{{ $toastMsg }}</span>
    <button onclick="document.getElementById('onboardingToast').classList.add('toast-hidden')"
            aria-label="Dismiss" class="ml-auto hover:opacity-60 transition-opacity focus:outline-none">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif

<!-- Onboarding Card -->
<div class="w-full max-w-5xl bg-surface-container-lowest border border-outline-variant rounded-2xl shadow-[0_12px_40px_-12px_rgba(0,0,0,0.1)] overflow-hidden">

    <!-- Card Header -->
    <div class="bg-primary px-xl py-lg text-on-primary">
        <div class="flex items-center gap-sm mb-sm">
            <span class="material-symbols-outlined text-[28px]"
                  style="font-variation-settings:'FILL' 1;">waving_hand</span>
            <span class="font-label-sm text-label-sm uppercase tracking-widest opacity-80">New Hire Onboarding</span>
        </div>
        <h1 class="font-headline-lg text-headline-lg leading-tight">
            Welcome, {{ $displayName }}!
        </h1>
        <p class="font-body-md text-body-md opacity-80 mt-xs">
            Before accessing your dashboard, it is compulsory to complete your employment profile. This information is used for payroll and other statutory compliance purposes.
        </p>
    </div>

    <!-- Steps Indicator -->
    <div class="flex items-center gap-0 border-b border-outline-variant bg-surface-container px-xl py-sm">
        <div class="flex items-center gap-xs">
            <span class="w-6 h-6 rounded-full bg-primary text-on-primary flex items-center justify-center text-[12px] font-bold shrink-0">1</span>
            <span class="font-label-sm text-label-sm text-primary font-semibold">Account Created</span>
        </div>
        <div class="flex-1 h-px bg-primary mx-sm"></div>
        <div class="flex items-center gap-xs">
            <span class="w-6 h-6 rounded-full bg-primary text-on-primary flex items-center justify-center text-[12px] font-bold shrink-0">2</span>
            <span class="font-label-sm text-label-sm text-primary font-semibold">Financial Details</span>
        </div>
        <div class="flex-1 h-px bg-outline-variant mx-sm"></div>
        <div class="flex items-center gap-xs">
            <span class="w-6 h-6 rounded-full bg-surface-container-highest text-secondary flex items-center justify-center text-[12px] font-bold shrink-0">3</span>
            <span class="font-label-sm text-label-sm text-secondary">Dashboard Access</span>
        </div>
    </div>

    <!-- Form Body -->
    <form id="onboardingForm" action="{{ route('onboarding.complete') }}" method="POST" enctype="multipart/form-data"
          class="px-xl py-lg flex flex-col gap-lg" novalidate>
        @csrf
          
        <input type="hidden" name="action" value="complete" class="appearance-none" />

        <!-- Emergency Contact -->
        <div class="bg-surface-container p-4 rounded-lg flex flex-col gap-sm border border-outline-variant">
            <h3 class="font-label-md text-label-md text-primary font-bold uppercase tracking-wider mb-xs flex items-center gap-xs">
                <span class="material-symbols-outlined text-[18px]">medical_services</span> Emergency Contact
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="emergencyContactName">Contact Name <span class="text-error normal-case font-normal">&nbsp;*</span></label>
                    <div class="relative input-wrapper">
                        <input id="emergencyContactName" name="emergencyContactName" type="text" required
                               placeholder="e.g. John Doe" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                </div>
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="emergencyContactRelation">Relationship <span class="text-error normal-case font-normal">&nbsp;*</span></label>
                    <div class="relative input-wrapper">
                        <select id="emergencyContactRelation" name="emergencyContactRelation" required
                                class="glosev-input appearance-none pr-10 bg-white">
                            <option value="" disabled selected>Select Relationship</option>
                            <option value="Spouse">Spouse</option>
                            <option value="Parent">Parent</option>
                            <option value="Sibling">Sibling</option>
                            <option value="Friend">Others</option>
                        </select>
                        <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-secondary">expand_more</span>
                    </div>
                </div>
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="contactPhone">Contact Phone <span class="text-error normal-case font-normal">&nbsp;*</span></label>
                    <div class="relative input-wrapper">
                        <input id="contactPhone" name="emergencyContactPhone" type="tel" required
                                placeholder="e.g. 012-3456789" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                    <p class="error-msg text-xs text-glosev-red mt-1 hidden font-medium">Please input using correct format.</p>
                </div>
            </div>
        </div>

        <!-- Bank Details -->
        <div class="bg-surface-container p-4 rounded-lg flex flex-col gap-sm border border-outline-variant">
            <h3 class="font-label-md text-label-md text-primary font-bold uppercase tracking-wider mb-xs flex items-center gap-xs">
                <span class="material-symbols-outlined text-[18px]">account_balance</span> Financial Details
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="bankName">Bank Name <span class="text-error normal-case font-normal">&nbsp;*</span></label>
                    <div class="relative input-wrapper">
                        <select id="bankName" name="bankName" required
                                class="glosev-input appearance-none pr-10 bg-white">
                            <option value="" disabled selected>Select Bank</option>
                            <option value="Affin Bank">Affin Bank</option>
                            <option value="Alliance Bank">Alliance Bank</option>
                            <option value="AmBank">AmBank</option>
                            <option value="Bank Islam">Bank Islam</option>
                            <option value="Bank Rakyat">Bank Rakyat</option>
                            <option value="Bank Simpanan Nasional (BSN)">Bank Simpanan Nasional (BSN)</option>
                            <option value="CIMB Bank">CIMB Bank</option>
                            <option value="GX Bank">GX Bank</option>
                            <option value="Hong Leong Bank">Hong Leong Bank</option>
                            <option value="HSBC Bank">HSBC Bank</option>
                            <option value="Maybank (Malayan Banking)">Maybank (Malayan Banking)</option>
                            <option value="Public Bank">Public Bank</option>
                            <option value="RHB Bank">RHB Bank</option>
                            <option value="Standard Chartered">Standard Chartered</option>
                            <option value="UOB (United Overseas Bank)">UOB (United Overseas Bank)</option>
                            <option value="OTHER">Other (Please specify)</option>
                        </select>
                        <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-secondary">expand_more</span>
                    </div>
                    <!-- The custom input container -->
                    <div id="customBankWrapper" style="display: none;" class="mt-3 w-full">
                        <label for="customBankName" class="block text-sm font-medium text-gray-700 mb-1">Specify Bank Name <span class="text-red-500">*</span></label>
                        <input type="text" id="customBankName" name="customBankName" 
                               placeholder="e.g. Bank Islam" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-600">
                    </div>
                </div>
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="accountNumber">Account Number <span class="text-error normal-case font-normal">&nbsp;*</span></label>
                    <div class="relative input-wrapper">
                        <input id="accountNumber" name="accountNumber" type="text" required
                                placeholder="e.g. 1122334455" inputmode="numeric" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                    <p class="error-msg text-xs text-glosev-red mt-1 hidden font-medium">Please input using correct format.</p>
                </div>
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="bankAccountHolderName">Account Holder Name <span class="text-error normal-case font-normal">&nbsp;*</span></label>
                    <div class="relative input-wrapper">
                        <input id="bankAccountHolderName" name="bankAccountHolderName" type="text" required
                                placeholder="e.g. Jane Doe" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                </div>
            </div>
            <p class="font-label-sm text-label-sm text-secondary flex items-center gap-xs mt-1">
                <span class="material-symbols-outlined text-[14px]">lock</span>
                This information is stored securely and used only for payroll processing.
            </p>
        </div>

        <!-- Statutory Details (KWSP / SOCSO / Tax) -->
        <div class="bg-surface-container p-4 rounded-lg flex flex-col gap-sm border border-outline-variant">
            <h3 class="font-label-md text-label-md text-primary font-bold uppercase tracking-wider mb-xs flex items-center gap-xs">
                <span class="material-symbols-outlined text-[18px]">verified_user</span> Statutory Details
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <!-- KWSP / EPF Number -->
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="kwspNumber">
                        KWSP / EPF Number
                    </label>
                    <div class="relative input-wrapper">
                        <input id="kwspNumber" name="kwspNumber" type="text"
                                placeholder="e.g. 123456789" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                    <p class="error-msg text-xs text-glosev-red mt-1 hidden font-medium">Please input using correct format.</p>
                    <p class="font-label-sm text-label-sm text-secondary flex items-center gap-xs">
                        <span class="material-symbols-outlined text-[14px]">info</span>
                        Employees' Provident Fund number.
                    </p>
                </div>

                <!-- SOCSO Number -->
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="socsoNumber">
                        SOCSO Number
                    </label>
                    <div class="relative input-wrapper">
                        <input id="socsoNumber" name="socsoNumber" type="text"
                                placeholder="e.g. 950101145566" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                    <p class="error-msg text-xs text-glosev-red mt-1 hidden font-medium">Please input using correct format.</p>
                    <p class="font-label-sm text-label-sm text-secondary flex items-center gap-xs">
                        <span class="material-symbols-outlined text-[14px]">info</span>
                        Social Security Organization number.
                    </p>
                </div>

                <!-- LHDN / Income Tax Number -->
                <div class="flex flex-col gap-xs">
                    <label class="glosev-label" for="lhdnNumber">
                        LHDN / Income Tax No.
                    </label>
                    <div class="relative input-wrapper">
                        <input id="lhdnNumber" name="taxNumber" type="text"
                                placeholder="e.g. IG12345678010" class="glosev-input appearance-none pr-10" />
                        <span class="validation-icon material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></span>
                    </div>
                    <p class="error-msg text-xs text-glosev-red mt-1 hidden font-medium">Please input using correct format.</p>
                    <p class="font-label-sm text-label-sm text-secondary flex items-center gap-xs">
                        <span class="material-symbols-outlined text-[14px]">info</span>
                        LHDN income tax reference number.
                    </p>
                </div>
            </div>
        </div>

        <!-- Document Uploads -->
        <div class="bg-surface-container p-4 rounded-lg flex flex-col gap-sm border border-outline-variant relative">
            <h3 class="font-label-md text-label-md text-primary font-bold uppercase tracking-wider mb-xs flex items-center gap-xs">
                <span class="material-symbols-outlined text-[18px]">folder</span> Document Uploads
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="flex flex-col gap-xs relative input-wrapper">
                    <label class="glosev-label" for="ic_file">IC Upload (IC / Passport Copy) <span class="text-red-600">*</span></label>
                    <input id="ic_file" name="ic_file" type="file" accept=".pdf,.jpg,.jpeg,.png" required class="glosev-input validate-blur" />
                    <p id="ic-error" class="hidden text-sm text-red-600 mt-1 font-medium">Please upload your IC / Passport copy.</p>
                </div>
                <div class="flex flex-col gap-xs relative input-wrapper">
                    <label class="glosev-label" for="cv_file">Curriculum Vitae (CV) (+ Certification) <span class="text-red-600">*</span></label>
                    <input id="cv_file" name="cv_file" type="file" accept=".pdf,.jpg,.jpeg,.png" required class="glosev-input validate-blur" />
                    <p id="cv-error" class="hidden text-sm text-red-600 mt-1 font-medium">Please upload your Curriculum Vitae (CV) (+ Certification).</p>
                </div>
            </div>
        </div>

        <!-- Company Assets Handover -->
        <div class="bg-surface-container p-4 rounded-lg flex flex-col gap-sm border border-outline-variant" id="assetHandoutSection">
            <div class="flex justify-between items-center mb-xs">
                <div>
                    <h3 class="font-label-md text-label-md text-primary font-bold uppercase tracking-wider flex items-center gap-xs">
                        <span class="material-symbols-outlined text-[18px]">devices</span> Company Assets Handover
                    </h3>
                    <p class="text-xs text-secondary mt-0.5">Record company equipment and devices issued during handover (optional at registration).</p>
                </div>
                <button type="button" onclick="addAssetRow()" class="bg-secondary-container text-on-secondary-container px-3 py-1.5 rounded-md text-sm font-semibold hover:bg-secondary hover:text-on-secondary transition-colors flex items-center gap-1 shadow-sm">
                    <span class="material-symbols-outlined text-[16px]">add</span> Add Asset
                </button>
            </div>

            <div id="assetContainer" class="flex flex-col gap-3">
                <div class="asset-row grid grid-cols-1 md:grid-cols-3 gap-4 p-3 bg-surface-container-lowest border border-outline-variant rounded-md relative">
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
                </div>
            </div>
            <p id="asset-error" class="hidden text-sm text-red-600 mt-1 font-medium">Please fill in the asset details.</p>
        </div>

        <!-- Privacy Notice -->
        <div class="bg-primary-fixed rounded-lg p-sm flex items-start gap-sm">
            <span class="material-symbols-outlined text-primary text-[20px] shrink-0 mt-[1px]"
                  style="font-variation-settings:'FILL' 1;">shield</span>
            <p class="font-body-md text-body-md text-on-surface">
                Your financial information is encrypted at rest and accessible only to authorised HR personnel. It will never be shared with third parties.
            </p>
        </div>

        <!-- Submit -->
        <div class="flex gap-sm pt-xs border-t border-outline-variant">
            <button type="submit" form="onboardingLogout" formnovalidate
               class="appearance-none flex-1 border border-outline-variant bg-surface-container-lowest text-on-surface
                      font-label-sm text-label-sm uppercase tracking-wider
                      h-[44px] rounded-md flex justify-center items-center gap-xs
                      hover:bg-surface-container active:scale-[0.98] transition-all duration-200
                      focus:outline-none focus:ring-2 focus:ring-outline">
                <span class="material-symbols-outlined text-[18px]">logout</span>
                Log Out
            </button>
            <button id="onboardSubmitBtn" type="submit"
                    class="appearance-none flex-[2] bg-primary text-on-primary
                           font-label-sm text-label-sm uppercase tracking-wider
                           h-[44px] rounded-md flex justify-center items-center gap-xs
                           hover:bg-primary-container active:scale-[0.98]
                           transition-all duration-200
                           focus:outline-none focus:ring-2 focus:ring-primary
                           focus:ring-offset-2 focus:ring-offset-surface-container-lowest
                           shadow-sm">
                <span class="material-symbols-outlined text-[18px]"
                      style="font-variation-settings: 'FILL' 1;">check_circle</span>
                Complete Setup &amp; Go to Dashboard
            </button>
        </div>
    </form>
    <form id="onboardingLogout" method="POST" action="{{ route('logout') }}">@csrf</form>
</div>

<script src="{{ asset('assets/js/onboarding.js') }}?v={{ time() }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Replace 'bankName' with the actual ID of the select element if different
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
});

// New rule (2026-12-29): the Back button on this page logs the user out. The extra history entry catches it here;
// where the browser skips that entry, the sign-in page it reaches signs the user out (EnsureOnboarded).
(function () {
    var logout = document.getElementById('onboardingLogout');
    if (!logout || !window.history || !history.pushState) {
        return;
    }
    history.pushState({ onboarding: true }, '', location.href);
    window.addEventListener('popstate', function () {
        logout.submit();
    });
})();
</script>

</body>
</html>
