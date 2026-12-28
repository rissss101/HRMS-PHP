/**
 * auth.js — SPA Logic for Glosev HRMS Authentication Module
 *
 * Responsibilities:
 *  1. switchView()               — Show/hide the three auth cards without page reload.
 *  2. togglePasswordVisibility() — Toggle password field visibility & update icon.
 *  3. init()                     — Open the correct card on page load (reads from
 *                                  the data-initial-card attribute set by the JSP).
 *  4. setupToast()               — Auto-dismiss the server-side toast after 6 seconds.
 *  5. Form validation            — Client-side email domain check + real-time
 *                                  password strength checker for the register form.
 *  6. Submission guard           — Disable submit buttons to prevent duplicate POSTs.
 *
 * Dependencies:
 *  - DOM elements with IDs: loginCard, registerCard, forgotCard, authenticatorCard,
 *    rightPanel, toast, loginForm, registerForm, forgotForm, authenticatorForm,
 *    regEmail, emailHelperText, regPassword,
 *    pwChecklist, pwCheck-length, pwCheck-uppercase, pwCheck-lowercase,
 *    pwCheck-number, pwCheck-special, pwCheck-notCommon.
 *  - CSS classes: .auth-card (style.css), .pw-check-valid, .pw-check-invalid (style.css).
 *  - Data attribute on <body>: data-initial-card (written by auth.jsp scriptlet).
 */

'use strict';

/* ------------------------------------------------------------------
 * CONSTANTS
 * ------------------------------------------------------------------ */

/** All card element IDs managed by this SPA. Add new ones here if needed. */
const CARD_IDS = ['loginCard', 'registerCard', 'forgotCard', 'authenticatorCard', 'resetCard'];

/**
 * Common/weak passwords blocked on the client side.
 * The server (AuthController.java) enforces an identical blacklist as
 * defence-in-depth — never rely solely on client-side validation.
 */
const COMMON_PASSWORDS = new Set([
    'password', 'password1', 'password12', 'password123',
    'admin', 'admin123', 'admin1234',
    'qwerty', 'qwert', 'qwerty123',
    '123456', '1234567', '12345678', '123456789',
    'letmein', 'welcome', 'iloveyou', 'monkey',
    'dragon', 'master', 'sunshine', 'princess',
    'glosev', 'glosev123', 'hrms', 'hrms123'
]);

/* ------------------------------------------------------------------
 * PUBLIC API
 * ------------------------------------------------------------------ */

/**
 * switchView(targetCardId)
 *
 * Hides every card in CARD_IDS, then reveals and re-animates
 * the card whose ID matches targetCardId.
 * On mobile (<768 px) it also scrolls the right panel into view.
 *
 * @param {string} targetCardId  - The id of the card <div> to show.
 */
function switchView(targetCardId) {
    CARD_IDS.forEach(function (id) {
        const el = document.getElementById(id);
        if (!el) return;

        if (id === targetCardId) {
            // Remove animation class, force reflow, re-add — replays @keyframes.
            el.classList.remove('auth-card');
            el.classList.remove('hidden');
            void el.offsetWidth; // trigger reflow
            el.classList.add('auth-card');
        } else {
            el.classList.add('hidden');
        }
    });

    // Smooth-scroll the right panel into view on mobile layouts.
    const panel = document.getElementById('rightPanel');
    if (panel && window.innerWidth < 768) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

/**
 * togglePasswordVisibility(inputId, triggerButton)
 *
 * Toggles the type attribute of a password <input> between
 * "password" and "text", and updates the Material Symbol icon.
 *
 * @param {string}      inputId       - The id of the target <input> element.
 * @param {HTMLElement} triggerButton - The <button> element that was clicked.
 */
function togglePasswordVisibility(inputId, triggerButton) {
    const input = document.getElementById(inputId);
    const icon  = triggerButton.querySelector('.material-symbols-outlined');
    if (!input || !icon) return;

    if (input.type === 'password') {
        input.type       = 'text';
        icon.textContent = 'visibility';
        triggerButton.setAttribute('aria-label', 'Hide password');
    } else {
        input.type       = 'password';
        icon.textContent = 'visibility_off';
        triggerButton.setAttribute('aria-label', 'Show password');
    }
}

/* ------------------------------------------------------------------
 * INITIALISATION (runs after DOM is ready)
 * ------------------------------------------------------------------ */

/* Allowed registration domains, from <body data-email-domains> (ALLOWED_EMAIL_DOMAINS). */
function hasAllowedDomain(email) {
    return (document.body.getAttribute('data-email-domains') || '').split(',')
        .some(function (domain) { return email.endsWith('@' + domain); });
}

(function init() {

    /* ---------------------------------------------------------------
     * 1. OPEN CORRECT CARD ON PAGE LOAD
     *
     * auth.jsp writes the server-resolved initial card ID into a
     * data attribute on <body>. This keeps auth.js a pure static file.
     * --------------------------------------------------------------- */
    const initialCard = document.body.getAttribute('data-initial-card') || 'loginCard';
    switchView(initialCard);


    /* ---------------------------------------------------------------
     * 2. AUTO-DISMISS TOAST after 6 seconds
     * --------------------------------------------------------------- */
    (function setupToast() {
        const toast = document.getElementById('toast');
        if (!toast) return;
        setTimeout(function () {
            toast.classList.add('toast-hidden');
        }, 6000);
    })();


    /* ---------------------------------------------------------------
     * 3. REAL-TIME PASSWORD STRENGTH CHECKER
     *
     * Shows a checklist beneath #regPassword that updates as the
     * user types. Each rule flips between .pw-check-valid /
     * .pw-check-invalid based on the current field value.
     * --------------------------------------------------------------- */
    const regPasswordInput = document.getElementById('regPassword');

    /**
     * Wires one password field to its checklist. Used by the register card
     * (ids pwChecklist / pwCheck-*) and the reset card (resetPwChecklist /
     * resetPwCheck-*). Adds _allPwChecksPassed() and _forceShowChecklist()
     * to the input for the submit handlers below.
     */
    function setupPwChecklist(passwordInput, pwChecklist, idPrefix) {
        if (!passwordInput || !pwChecklist) return;

        /**
         * Password rule definitions.
         * Each entry has:
         *   el   — the DOM element reference (wired below)
         *   test — function(string) → boolean
         */
        const pwChecks = {
            length:    { el: null, test: function (pw) { return pw.length >= 14; } },
            uppercase: { el: null, test: function (pw) { return /[A-Z]/.test(pw); } },
            lowercase: { el: null, test: function (pw) { return /[a-z]/.test(pw); } },
            number:    { el: null, test: function (pw) { return (pw.match(/[0-9]/g) || []).length >= 2; } },
            special:   { el: null, test: function (pw) { return (pw.match(/[!@#$%^&*()\-_=+\[\]{};':",.<>/?\\|`~]/g) || []).length >= 2; } },
            notCommon: { el: null, test: function (pw) { return !COMMON_PASSWORDS.has(pw.toLowerCase()); } }
        };

        pwChecks.length.el    = document.getElementById(idPrefix + 'length');
        pwChecks.uppercase.el = document.getElementById(idPrefix + 'uppercase');
        pwChecks.lowercase.el = document.getElementById(idPrefix + 'lowercase');
        pwChecks.number.el    = document.getElementById(idPrefix + 'number');
        pwChecks.special.el   = document.getElementById(idPrefix + 'special');
        pwChecks.notCommon.el = document.getElementById(idPrefix + 'notCommon');

        /**
         * Runs all checks against pw and updates each checklist row.
         * Called on every `input` event and also on form submit attempt.
         */
        function updatePwChecklist(pw) {
            if (pw.length > 0) {
                pwChecklist.classList.remove('hidden');
            }

            Object.values(pwChecks).forEach(function (check) {
                if (!check.el) return;
                const passed = check.test(pw);
                const typed  = pw.length > 0;

                check.el.classList.toggle('pw-check-valid',   passed && typed);
                check.el.classList.toggle('pw-check-invalid', !passed && typed);

                const icon = check.el.querySelector('.pw-check-icon');
                if (icon) {
                    if (!typed)        icon.textContent = 'radio_button_unchecked';
                    else if (passed)   icon.textContent = 'check_circle';
                    else               icon.textContent = 'cancel';
                }
            });
        }

        passwordInput.addEventListener('input', function () {
            updatePwChecklist(this.value);
        });

        // Expose for use in the form submit handler below.
        passwordInput._allPwChecksPassed = function () {
            return Object.values(pwChecks).every(function (c) {
                return c.test(passwordInput.value);
            });
        };
        passwordInput._forceShowChecklist = function () {
            updatePwChecklist(passwordInput.value);
        };
    }

    setupPwChecklist(regPasswordInput, document.getElementById('pwChecklist'), 'pwCheck-');

    const resetPasswordInput = document.getElementById('resetPassword');
    setupPwChecklist(resetPasswordInput, document.getElementById('resetPwChecklist'), 'resetPwCheck-');


    /* ---------------------------------------------------------------
     * 4. CLIENT-SIDE FORM VALIDATION — Register: email domain + password
     *
     * A single unified submit listener handles both checks.
     * It calls e.stopImmediatePropagation() on failure so the
     * submission guard (step 5) does not run and disable the button.
     * --------------------------------------------------------------- */
    const registerForm  = document.getElementById('registerForm');
    const regEmailInput = document.getElementById('regEmail');
    const emailHelper   = document.getElementById('emailHelperText');

    if (registerForm) {
        registerForm.addEventListener('submit', function (e) {
            let isValid = true;

            const regConfirmPasswordInput = document.getElementById('regConfirmPassword');
            const pwMatchHelperText = document.getElementById('pwMatchHelperText');
            if (regPasswordInput && regConfirmPasswordInput) {
                if (regPasswordInput.value !== regConfirmPasswordInput.value) {
                    isValid = false;
                    regConfirmPasswordInput.classList.add('border-error');
                    regConfirmPasswordInput.classList.remove('border-outline-variant');
                    if (pwMatchHelperText) pwMatchHelperText.classList.remove('hidden');
                } else {
                    regConfirmPasswordInput.classList.remove('border-error');
                    regConfirmPasswordInput.classList.add('border-outline-variant');
                    if (pwMatchHelperText) pwMatchHelperText.classList.add('hidden');
                }
            }

            // — Email domain check ——————————————————————————————————
            if (regEmailInput) {
                const email = regEmailInput.value.trim().toLowerCase();
                if (!hasAllowedDomain(email)) {
                    isValid = false;
                    regEmailInput.classList.add('border-error');
                    regEmailInput.classList.remove('border-outline-variant');
                    if (emailHelper) {
                        emailHelper.classList.add('text-error');
                        emailHelper.classList.remove('text-secondary');
                    }
                    regEmailInput.focus();
                }
            }

            // — Password strength check ——————————————————————————————
            if (regPasswordInput && typeof regPasswordInput._allPwChecksPassed === 'function') {
                if (!regPasswordInput._allPwChecksPassed()) {
                    isValid = false;
                    regPasswordInput._forceShowChecklist();
                    if (isValid === false && regEmailInput &&
                        hasAllowedDomain(regEmailInput.value.trim().toLowerCase())) {
                        // Email is fine; shift focus to password
                        regPasswordInput.focus();
                    }
                }
            }

            if (!isValid) {
                e.preventDefault();
                e.stopImmediatePropagation(); // Prevents submission guard from disabling the button
            }
        });

        // Restore email field styling as the user corrects the address
        if (regEmailInput) {
            regEmailInput.addEventListener('input', function () {
                this.classList.remove('border-error');
                this.classList.add('border-outline-variant');
                if (emailHelper) {
                    emailHelper.classList.remove('text-error');
                    emailHelper.classList.add('text-secondary');
                }
            });
        }
    }


    /* ---------------------------------------------------------------
     * 4b. CLIENT-SIDE FORM VALIDATION — Reset password (new card):
     *     the passwords must match and pass the register rules.
     *     The server checks both again.
     * --------------------------------------------------------------- */
    const resetForm = document.getElementById('resetForm');

    if (resetForm && resetPasswordInput) {
        resetForm.addEventListener('submit', function (e) {
            let isValid = true;

            const confirmInput = document.getElementById('resetConfirmPassword');
            const matchHelper  = document.getElementById('resetPwMatchHelperText');
            if (confirmInput) {
                const matches = resetPasswordInput.value === confirmInput.value;
                if (!matches) isValid = false;
                confirmInput.classList.toggle('border-error', !matches);
                confirmInput.classList.toggle('border-outline-variant', matches);
                if (matchHelper) matchHelper.classList.toggle('hidden', matches);
            }

            if (typeof resetPasswordInput._allPwChecksPassed === 'function' &&
                !resetPasswordInput._allPwChecksPassed()) {
                isValid = false;
                resetPasswordInput._forceShowChecklist();
                resetPasswordInput.focus();
            }

            if (!isValid) {
                e.preventDefault();
                e.stopImmediatePropagation(); // Prevents submission guard from disabling the button
            }
        });
    }


    /* ---------------------------------------------------------------
     * 5. SUBMISSION GUARD — Disable submit button to prevent double-POST
     *
     * Checks e.defaultPrevented first so a failed validation does not
     * accidentally lock the button.
     * --------------------------------------------------------------- */
    ['loginForm', 'registerForm', 'forgotForm', 'authenticatorForm', 'resetForm'].forEach(function (formId) {
        const form = document.getElementById(formId);
        if (!form) return;

        form.addEventListener('submit', function (e) {
            // If a prior listener (validation) already blocked submission, do nothing.
            if (e.defaultPrevented) return;

            const btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                btn.innerHTML =
                    '<span class="material-symbols-outlined text-[18px] animate-spin">' +
                    'progress_activity</span>&nbsp;Processing\u2026';
            }
        });
    });

})(); // end init
