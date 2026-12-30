{{-- Replaces: hrms-java/HRMS/web/auth.jsp --}}
@php
    // Two cards exist only when the controller allows them, never via ?view=: the reset card (behind a valid e-mailed link)
    // and the authenticator card (behind a valid activation link, or after the right password).
    $initialCard = match (true) {
        $resetAction !== null => 'resetCard',
        $authenticator !== null => 'authenticatorCard',
        default => ['register' => 'registerCard', 'forgot' => 'forgotCard'][$view] ?? 'loginCard',
    };
    $toastMessage = $errorMsg ?? $successMsg;
    $toastBg = $errorMsg !== null
        ? 'bg-error-container border-outline-variant text-on-error-container'
        : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed';
    $toastIcon = $errorMsg !== null ? 'error' : 'check_circle';
    $domainList = '@'.implode(' or @', $domains);
    $emailPlaceholder = 'yourname@'.($domains[0] ?? '');
@endphp
<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Glosev HRMS - Sign In</title>
        <meta name="description"
              content="Sign in to Glosev HRMS — the streamlined HR management platform built for clarity, speed, and professional rigour in human capital management." />

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
        <link rel="stylesheet"
              href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" />
        <link rel="stylesheet"
              href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" />

        <script
        src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>

        <script
        src="{{ asset('assets/js/tailwind-config.js') }}"></script>

        <link rel="stylesheet"
              href="{{ asset('assets/css/style.css') }}" />
    {{-- Phone layout only (everything in it is inside a max-width: 767px media query) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
    </head>


    <body class="bg-surface-container-lowest text-on-surface font-body-lg antialiased
          selection:bg-primary-fixed selection:text-on-primary-fixed" data-initial-card="{{ $initialCard }}" data-email-domains="{{ implode(',', $domains) }}">

        @if ($toastMessage !== null)
        <div id="toast" role="alert" aria-live="assertive" class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
             rounded-lg shadow-lg border text-body-md font-semibold
             max-w-sm w-[calc(100%-2rem)] {{ $toastBg }}">
            <span class="material-symbols-outlined text-[20px] shrink-0"
                  style="font-variation-settings: 'FILL' 1;">
                {{ $toastIcon }}
            </span>
            <span class="flex-1">
                {{ $toastMessage }}
            </span>
            <button
                onclick="document.getElementById('toast').classList.add('toast-hidden')"
                aria-label="Dismiss notification"
                class="ml-auto hover:opacity-60 transition-opacity focus:outline-none">
                <span
                    class="material-symbols-outlined text-[18px]">close</span>
            </button>
        </div>
        @endif

        <main
            class="min-h-screen w-full flex flex-col md:grid md:grid-cols-2">

            <!-- =================================================================
LEFT PANEL — Branding & Illustration
================================================================= -->
            <section class="flex flex-col justify-between
                     bg-surface-container-lowest border-b md:border-b-0 md:border-r border-surface-variant
                     relative overflow-hidden p-2 md:p-3"
         style="background:linear-gradient(135deg,#f8fafc 0%,#eef2f7 100%);">


                <!-- Framed photo -->
                <div class="relative z-10 w-full flex-grow min-h-[320px] md:min-h-0
                            p-1.5 bg-white border border-slate-200 rounded-2xl shadow-sm">
                    <img src="{{ asset('Upload/Media/LoginImage.jpg') }}"
                         alt="Glosev office"
                         class="absolute inset-1.5 w-[calc(100%-0.75rem)] h-[calc(100%-0.75rem)] object-cover rounded-xl" />
                </div>
            </section>

            <!-- =================================================================
RIGHT PANEL — SPA Auth Forms
(auth.js shows/hides individual cards; all three are in the DOM)
================================================================= -->
            <section id="rightPanel" class="flex flex-col justify-center items-center bg-surface
                     p-lg md:p-container-margin relative w-full flex-grow">

                <!-- ---------------------------------------------------------------
                CARD 1 — LOGIN  (default visible; shown by auth.js init)
                --------------------------------------------------------------- -->
                <div id="loginCard" class="auth-card w-full max-w-[440px]
                     bg-surface-container-lowest border border-outline-variant
                     rounded-xl p-lg md:p-xl
                     shadow-[0_12px_24px_-12px_rgba(0,0,0,0.05)]">

                    <div class="mb-xl text-center md:text-left">
                        <h2 class="font-headline-lg-mobile md:font-headline-lg
                            text-headline-lg-mobile md:text-headline-lg
                            text-on-surface mb-xs">
                            Sign In to Your Account
                        </h2>
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Enter your credentials to access the HR
                            portal.
                        </p>
                    </div>

                    <form id="loginForm" action="{{ route('auth.login') }}" method="POST"
                          class="flex flex-col gap-lg" novalidate>
                        @csrf
                        <input type="hidden" name="action"
                               value="login" />

                        <!-- Work Email -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="loginEmail">Work Email</label>
                            <input id="loginEmail" name="email"
                                   type="email"
                                   placeholder="name@company.com" required
                                   autocomplete="email" class="w-full px-sm py-[10px]
                                   bg-surface-container-lowest border border-outline-variant rounded
                                   font-body-md text-body-md text-on-surface
                                   placeholder:text-secondary-fixed-dim
                                   focus:outline-none focus:border-on-surface focus:ring-0
                                   transition-colors duration-200" />
                        </div>

                        <!-- Password -->
                        <div class="flex flex-col gap-xs">
                            <div
                                class="flex justify-between items-center w-full">
                                <label
                                    class="font-label-sm text-label-sm text-on-surface uppercase"
                                    for="loginPassword">Password</label>
                                <button type="button"
                                        id="forgotPasswordLink"
                                        onclick="switchView('forgotCard')"
                                        class="font-label-sm text-label-sm text-primary
                                        hover:underline focus:outline-none
                                        focus:ring-2 focus:ring-primary
                                        focus:ring-offset-2 focus:ring-offset-surface-container-lowest
                                        rounded-sm transition-all">
                                    Forgot Password?
                                </button>
                            </div>
                            <div class="relative">
                                <input id="loginPassword"
                                       name="password" type="password"
                                       placeholder="••••••••" required
                                       autocomplete="current-password"
                                       class="w-full px-sm py-[10px] pr-10
                                       bg-surface-container-lowest border border-outline-variant rounded
                                       font-body-md text-body-md text-on-surface
                                       placeholder:text-secondary-fixed-dim
                                       focus:outline-none focus:border-on-surface focus:ring-0
                                       transition-colors duration-200" />
                                <button type="button"
                                        aria-label="Toggle password visibility"
                                        onclick="togglePasswordVisibility('loginPassword', this)"
                                        class="absolute right-sm top-1/2 -translate-y-1/2
                                        text-secondary hover:text-on-surface
                                        transition-colors focus:outline-none">
                                    <span
                                        class="material-symbols-outlined text-[20px]">visibility_off</span>
                                </button>
                            </div>
                        </div>

                        <!-- Submit -->
                        <div class="mt-xs">
                            <button id="loginSubmitBtn" type="submit"
                                    class="w-full bg-primary text-on-primary
                                    font-label-sm text-label-sm uppercase tracking-wider
                                    h-[48px] px-6 rounded-md flex justify-center items-center gap-2
                                    hover:bg-primary-container active:scale-[0.98]
                                    transition-all duration-200
                                    focus:outline-none focus:ring-2 focus:ring-primary
                                    focus:ring-offset-2 focus:ring-offset-surface-container-lowest
                                    shadow-sm">
                                <span
                                    class="material-symbols-outlined text-[20px]"
                                    style="font-variation-settings: 'FILL' 1;">login</span>
                                Sign In
                            </button>
                        </div>
                    </form>

                    <!-- Footer -->
                    <div
                        class="mt-xl pt-lg border-t border-surface-variant text-center">
                        <p
                            class="font-body-md text-body-md text-secondary">
                            New to Glosev HRMS?
                            <button type="button"
                                    onclick="switchView('registerCard')"
                                    class="text-on-surface font-semibold hover:underline focus:outline-none">
                                Request Access
                            </button>
                        </p>
                    </div>
                </div><!-- /#loginCard -->

                <!-- ---------------------------------------------------------------
                CARD 2 — REGISTER  (hidden by default)
                --------------------------------------------------------------- -->
                <div id="registerCard" class="auth-card hidden w-full max-w-[440px]
                     bg-surface-container-lowest border border-outline-variant
                     rounded-xl p-lg md:p-xl
                     shadow-[0_12px_24px_-12px_rgba(0,0,0,0.05)]">

                    <div class="mb-xl text-center md:text-left">
                        <h2 class="font-headline-lg-mobile md:font-headline-lg
                            text-headline-lg-mobile md:text-headline-lg
                            text-on-surface mb-xs">
                            Request Portal Access
                        </h2>
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Submit your details. An administrator will
                            review and approve your account.
                        </p>
                    </div>

                    <form id="registerForm" action="{{ route('auth.register') }}" method="POST"
                          class="flex flex-col gap-lg" novalidate>
                        @csrf
                        <input type="hidden" name="action"
                               value="register" />

                        <!-- Full Name -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regFullName">Full Name</label>
                            <input id="regFullName" name="fullName"
                                   type="text"
                                   placeholder="e.g. Maria Santos" required
                                   autocomplete="name" class="w-full px-sm py-[10px]
                                   bg-surface-container-lowest border border-outline-variant rounded
                                   font-body-md text-body-md text-on-surface
                                   placeholder:text-secondary-fixed-dim
                                   focus:outline-none focus:border-on-surface focus:ring-0
                                   transition-colors duration-200" />
                        </div>

                        <!-- Work Email -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regEmail">Work Email</label>
                            <input id="regEmail" name="email"
                                   type="email"
                                   placeholder="{{ $emailPlaceholder }}"
                                   required autocomplete="email" class="w-full px-sm py-[10px]
                                   bg-surface-container-lowest border border-outline-variant rounded
                                   font-body-md text-body-md text-on-surface
                                   placeholder:text-secondary-fixed-dim
                                   focus:outline-none focus:border-on-surface focus:ring-0
                                   transition-colors duration-200" />
                            <!-- Domain constraint helper -->
                            <p id="emailHelperText"
                               class="font-label-sm text-label-sm text-secondary flex items-center gap-xs">
                                <span
                                    class="material-symbols-outlined text-[14px]">info</span>
                                Must be a <strong
                                    class="text-on-surface">&nbsp;{{ $domainList }}</strong>&nbsp;address
                            </p>
                        </div>

                        <!-- Phone Number -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regPhone">Phone Number</label>
                            <input id="regPhone" name="phone" type="tel"
                                   placeholder="+60 12-345 6789"
                                   autocomplete="tel" class="w-full px-sm py-[10px]
                                   transition-colors duration-200" />
                        </div>

                        <!-- Home Address -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regAddress">Home Address</label>
                            <textarea id="regAddress" name="address"
                                      rows="2"
                                      placeholder="Street, City, Province"
                                      autocomplete="street-address" class="w-full px-sm py-[10px] resize-none
                                      bg-surface-container-lowest border border-outline-variant rounded
                                      font-body-md text-body-md text-on-surface
                                      placeholder:text-secondary-fixed-dim
                                      focus:outline-none focus:border-on-surface focus:ring-0
                                      transition-colors duration-200"></textarea>
                        </div>

                        <!-- Department -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regDepartment">Department</label>
                            <select id="regDepartment"
                                    name="departmentId" required class="w-full px-sm py-[10px]
                                    bg-surface-container-lowest border border-outline-variant rounded
                                    font-body-md text-body-md text-on-surface
                                    focus:outline-none focus:border-on-surface focus:ring-0
                                    transition-colors duration-200">
                                <option value="" disabled selected>
                                    Select a Department</option>
                                    @foreach ($departments as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Account Type — Phase 4: Only Staff (1) & Supervisor (2) may self-register -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regRole">Account Type</label>
                            <select id="regRole" name="roleId" required
                                    onchange="onRoleChange(this.value)"
                                    class="w-full px-sm py-[10px]
                                    bg-surface-container-lowest border border-outline-variant rounded
                                    font-body-md text-body-md text-on-surface
                                    focus:outline-none focus:border-on-surface focus:ring-0
                                    transition-colors duration-200">
                                <option value="" disabled selected>Select Account Type</option>
                                <!-- role_id = 2 → Supervisor (system access role) -->
                                <option value="2">Supervisor</option>
                                <!-- role_id = 1 → Staff (system access role) -->
                                <option value="1">Staff</option>
                            </select>
                        </div>

                        <!-- Employment Type — HR contract status, revealed only for Staff -->
                        <!-- Strictly separate from role_id (system access). Values: Permanent / Contract / Intern -->
                        <div id="employmentTypeDiv" class="flex flex-col gap-xs" style="display:none;">
                            <label class="font-label-sm text-label-sm text-on-surface uppercase" for="regEmploymentType">
                                Employment Type
                            </label>
                            <select id="regEmploymentType" name="employmentType"
                                    onchange="onEmploymentTypeChange(this.value)"
                                    disabled
                                    class="w-full px-sm py-[10px]
                                    bg-surface-container-lowest border border-outline-variant rounded
                                    font-body-md text-body-md text-on-surface
                                    focus:outline-none focus:border-on-surface focus:ring-0
                                    transition-colors duration-200">
                                <option value="" disabled selected>Select Employment Type</option>
                                <option value="Permanent">Permanent</option>
                                <option value="Contract">Contract</option>
                                <option value="Intern">Intern</option>
                            </select>
                        </div>

                        <!-- Intern Duration — revealed when Intern is selected (Phase 2) -->
                        <div id="internDurationDiv" class="flex flex-col gap-xs" style="display:none;">
                            <label class="font-label-sm text-label-sm text-on-surface uppercase" for="regInternDuration">
                                Internship Duration (Months)
                            </label>
                            <select id="regInternDuration" name="internDuration"
                                    class="w-full px-sm py-[10px]
                                    bg-surface-container-lowest border border-outline-variant rounded
                                    font-body-md text-body-md text-on-surface
                                    focus:outline-none focus:border-on-surface focus:ring-0
                                    transition-colors duration-200">
                                <option value="" disabled selected>Select Duration</option>
                                <option value="2">2 Months</option>
                                <option value="3">3 Months</option>
                                <option value="4">4 Months</option>
                                <option value="5">5 Months</option>
                                <option value="6">6 Months</option>
                            </select>
                        </div>

                        <!-- Password -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="regPassword">Password</label>
                            <div class="relative">
                                <input id="regPassword" name="password"
                                       type="password"
                                       placeholder="Create a strong password"
                                       required autocomplete="new-password"
                                       class="w-full px-sm py-[10px] pr-10
                                       bg-surface-container-lowest border border-outline-variant rounded
                                       font-body-md text-body-md text-on-surface
                                       placeholder:text-secondary-fixed-dim
                                       focus:outline-none focus:border-on-surface focus:ring-0
                                       transition-colors duration-200" />
                                <button type="button"
                                        aria-label="Toggle password visibility"
                                        onclick="togglePasswordVisibility('regPassword', this)"
                                        class="absolute right-sm top-1/2 -translate-y-1/2
                                        text-secondary hover:text-on-surface
                                        transition-colors focus:outline-none">
                                    <span
                                        class="material-symbols-outlined text-[20px]">visibility_off</span>
                                </button>
                            </div>
                        </div>

                        <!-- Confirm Password -->
                        <div class="flex flex-col gap-xs mt-2">
                            <label class="font-label-sm text-label-sm text-on-surface uppercase" for="regConfirmPassword">Confirm Password</label>
                            <div class="relative">
                                <input id="regConfirmPassword" name="confirmPassword" type="password" placeholder="Confirm your password" required autocomplete="new-password"
                                       class="w-full px-sm py-[10px] pr-10 bg-surface-container-lowest border border-outline-variant rounded font-body-md text-body-md text-on-surface focus:outline-none focus:border-on-surface focus:ring-0 transition-colors duration-200" />
                                <button type="button" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('regConfirmPassword', this)"
                                        class="absolute right-sm top-1/2 -translate-y-1/2 text-secondary hover:text-on-surface transition-colors focus:outline-none">
                                    <span class="material-symbols-outlined text-[20px]">visibility_off</span>
                                </button>
                            </div>
                            <p id="pwMatchHelperText" class="font-label-sm text-label-sm text-error hidden flex items-center gap-xs mt-1">
                                <span class="material-symbols-outlined text-[14px]">error</span> Passwords do not match
                            </p>
                        </div>
                        <!-- Password Strength Checklist - toggled by auth.js -->
                        <div id="pwChecklist" class="pw-checklist hidden">
                            <div id="pwCheck-length" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>At least 14 characters</span>
                            </div>
                            <div id="pwCheck-uppercase" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains an uppercase letter (A&ndash;Z)</span>
                            </div>
                            <div id="pwCheck-lowercase" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains a lowercase letter (a&ndash;z)</span>
                            </div>
                            <div id="pwCheck-number" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains at least 2 numbers (0&ndash;9)</span>
                            </div>
                            <div id="pwCheck-special" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains at least 2 special characters (!@#$%&hellip;)</span>
                            </div>
                            <div id="pwCheck-notCommon" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Not a commonly used password</span>
                            </div>
                        </div>

                        <!-- Submit -->
                        <div class="mt-xs">
                            <button id="registerSubmitBtn" type="submit"
                                    class="w-full bg-primary text-on-primary
                                    font-label-sm text-label-sm uppercase tracking-wider
                                    h-[48px] px-6 rounded-md flex justify-center items-center gap-2
                                    hover:bg-primary-container active:scale-[0.98]
                                    transition-all duration-200
                                    focus:outline-none focus:ring-2 focus:ring-primary
                                    focus:ring-offset-2 focus:ring-offset-surface-container-lowest
                                    shadow-sm">
                                <span
                                    class="material-symbols-outlined text-[20px]"
                                    style="font-variation-settings: 'FILL' 1;">person_add</span>
                                Request Access
                            </button>
                        </div>
                    </form>

                    <!-- Footer -->
                    <div
                        class="mt-xl pt-lg border-t border-surface-variant text-center">
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Already have an account?
                            <button type="button"
                                    onclick="switchView('loginCard')"
                                    class="text-on-surface font-semibold hover:underline focus:outline-none">
                                Back to Sign In
                            </button>
                        </p>
                    </div>
                </div><!-- /#registerCard -->

                <!-- ---------------------------------------------------------------
                CARD 3 — FORGOT PASSWORD  (hidden by default)
                --------------------------------------------------------------- -->
                <div id="forgotCard" class="auth-card hidden w-full max-w-[440px]
                     bg-surface-container-lowest border border-outline-variant
                     rounded-xl p-lg md:p-xl
                     shadow-[0_12px_24px_-12px_rgba(0,0,0,0.05)]">

                    <div class="mb-xl text-center md:text-left">
                        <!-- Icon badge -->
                        <div class="inline-flex items-center justify-center
                             w-12 h-12 rounded-xl bg-primary-fixed mb-md">
                            <span
                                class="material-symbols-outlined text-primary text-[24px]"
                                style="font-variation-settings: 'FILL' 1;">lock_reset</span>
                        </div>
                        <h2 class="font-headline-lg-mobile md:font-headline-lg
                            text-headline-lg-mobile md:text-headline-lg
                            text-on-surface mb-xs">
                            Reset Your Password
                        </h2>
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Enter your registered work email. We'll send
                            a password reset link to your inbox.
                        </p>
                    </div>

                    <form id="forgotForm" action="{{ route('auth.forgot') }}" method="POST"
                          class="flex flex-col gap-lg" novalidate>
                        @csrf
                        <input type="hidden" name="action"
                               value="forgot" />

                        <!-- Work Email -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="forgotEmail">Work Email</label>
                            <input id="forgotEmail" name="email"
                                   type="email"
                                   placeholder="{{ $emailPlaceholder }}"
                                   required autocomplete="email" class="w-full px-sm py-[10px]
                                   bg-surface-container-lowest border border-outline-variant rounded
                                   font-body-md text-body-md text-on-surface
                                   placeholder:text-secondary-fixed-dim
                                   focus:outline-none focus:border-on-surface focus:ring-0
                                   transition-colors duration-200" />
                        </div>

                        <!-- Submit -->
                        <div class="mt-xs">
                            <button id="forgotSubmitBtn" type="submit"
                                    class="w-full bg-primary text-on-primary
                                    font-label-sm text-label-sm uppercase tracking-wider
                                    h-[48px] px-6 rounded-md flex justify-center items-center gap-2
                                    hover:bg-primary-container active:scale-[0.98]
                                    transition-all duration-200
                                    focus:outline-none focus:ring-2 focus:ring-primary
                                    focus:ring-offset-2 focus:ring-offset-surface-container-lowest
                                    shadow-sm">
                                <span
                                    class="material-symbols-outlined text-[20px]"
                                    style="font-variation-settings: 'FILL' 1;">send</span>
                                Send Reset Link
                            </button>
                        </div>
                    </form>

                    <!-- Footer -->
                    <div
                        class="mt-xl pt-lg border-t border-surface-variant text-center">
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Remembered your password?
                            <button type="button"
                                    onclick="switchView('loginCard')"
                                    class="text-on-surface font-semibold hover:underline focus:outline-none">
                                Back to Sign In
                            </button>
                        </p>
                    </div>
                </div><!-- /#forgotCard -->

                @if ($authenticator !== null)
                <!-- ---------------------------------------------------------------
                CARD 4 — AUTHENTICATOR APP  (changed on request, 2026-12-26: Java
                asked for the e-mailed activation code here)
                --------------------------------------------------------------- -->
                <div id="authenticatorCard" class="auth-card w-full max-w-[440px]
                     bg-surface-container-lowest border border-outline-variant
                     rounded-xl p-lg md:p-xl
                     shadow-[0_12px_24px_-12px_rgba(0,0,0,0.05)]">

                    <div class="mb-lg text-center md:text-left">
                        <div class="inline-flex items-center justify-center
                             w-12 h-12 rounded-xl bg-primary-fixed mb-md">
                            <span
                                class="material-symbols-outlined text-primary text-[24px]"
                                style="font-variation-settings: 'FILL' 1;">{{ $authenticator['setUp'] ? 'qr_code_scanner' : 'phonelink_lock' }}</span>
                        </div>
                        <h2 class="font-headline-lg-mobile md:font-headline-lg
                            text-headline-lg-mobile md:text-headline-lg
                            text-on-surface mb-xs">
                            {{ $authenticator['setUp'] ? 'Set Up Your Authenticator' : 'Enter Your Code' }}
                        </h2>
                        <p
                            class="font-body-md text-body-md text-secondary">
                            {{ $authenticator['setUp']
                                ? 'Connect an authenticator app to your account. You will need its code each time you sign in.'
                                : 'Open your authenticator app and enter the 6-digit code for Glosev HRMS.' }}
                        </p>
                    </div>

                    @include('auth._authenticator', [
                        'inputClass' => 'w-full px-sm py-[10px] bg-surface-container-lowest border border-outline-variant rounded
                                         text-on-surface placeholder:text-secondary-fixed-dim
                                         focus:outline-none focus:border-on-surface focus:ring-0 transition-colors duration-200',
                        'buttonClass' => 'w-full bg-primary text-on-primary font-label-sm text-label-sm uppercase tracking-wider
                                          h-[48px] px-6 rounded-md flex justify-center items-center gap-2
                                          hover:bg-primary-container active:scale-[0.98] transition-all duration-200
                                          focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2
                                          focus:ring-offset-surface-container-lowest shadow-sm',
                    ])

                    <!-- Footer: a real link, so the signed address is left behind -->
                    <div
                        class="mt-xl pt-lg border-t border-surface-variant text-center">
                        <p
                            class="font-body-md text-body-md text-secondary">
                            @if (! $authenticator['setUp'])
                            Lost your phone? Ask the Super Admin to reset your authenticator.<br />
                            @endif
                            <a href="{{ route('login') }}"
                               class="text-on-surface font-semibold hover:underline focus:outline-none">
                                Back to Sign In
                            </a>
                        </p>
                    </div>
                </div><!-- /#authenticatorCard -->
                @endif

                @if ($resetAction !== null)
                <!-- ---------------------------------------------------------------
                CARD 5 — SET A NEW PASSWORD  (new; only rendered behind a valid
                e-mailed reset link)
                --------------------------------------------------------------- -->
                <div id="resetCard" class="auth-card hidden w-full max-w-[440px]
                     bg-surface-container-lowest border border-outline-variant
                     rounded-xl p-lg md:p-xl
                     shadow-[0_12px_24px_-12px_rgba(0,0,0,0.05)]">

                    <div class="mb-xl text-center md:text-left">
                        <div class="inline-flex items-center justify-center
                             w-12 h-12 rounded-xl bg-primary-fixed mb-md">
                            <span
                                class="material-symbols-outlined text-primary text-[24px]"
                                style="font-variation-settings: 'FILL' 1;">password</span>
                        </div>
                        <h2 class="font-headline-lg-mobile md:font-headline-lg
                            text-headline-lg-mobile md:text-headline-lg
                            text-on-surface mb-xs">
                            Set a New Password
                        </h2>
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Choose a new password for your account.
                        </p>
                    </div>

                    <form id="resetForm" action="{{ $resetAction }}" method="POST"
                          class="flex flex-col gap-lg" novalidate>
                        @csrf

                        <!-- Account (read-only; also lets password managers save the new password) -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="resetEmail">Work Email</label>
                            <input id="resetEmail" type="email" value="{{ $resetEmail }}"
                                   readonly autocomplete="username" class="w-full px-sm py-[10px]
                                   bg-surface-container-low border border-outline-variant rounded
                                   font-body-md text-body-md text-secondary
                                   focus:outline-none focus:ring-0" />
                        </div>

                        <!-- New Password -->
                        <div class="flex flex-col gap-xs">
                            <label
                                class="font-label-sm text-label-sm text-on-surface uppercase"
                                for="resetPassword">New Password</label>
                            <div class="relative">
                                <input id="resetPassword" name="password"
                                       type="password"
                                       placeholder="Create a strong password"
                                       required autocomplete="new-password"
                                       class="w-full px-sm py-[10px] pr-10
                                       bg-surface-container-lowest border border-outline-variant rounded
                                       font-body-md text-body-md text-on-surface
                                       placeholder:text-secondary-fixed-dim
                                       focus:outline-none focus:border-on-surface focus:ring-0
                                       transition-colors duration-200" />
                                <button type="button"
                                        aria-label="Toggle password visibility"
                                        onclick="togglePasswordVisibility('resetPassword', this)"
                                        class="absolute right-sm top-1/2 -translate-y-1/2
                                        text-secondary hover:text-on-surface
                                        transition-colors focus:outline-none">
                                    <span
                                        class="material-symbols-outlined text-[20px]">visibility_off</span>
                                </button>
                            </div>
                        </div>

                        <!-- Confirm New Password -->
                        <div class="flex flex-col gap-xs mt-2">
                            <label class="font-label-sm text-label-sm text-on-surface uppercase" for="resetConfirmPassword">Confirm New Password</label>
                            <div class="relative">
                                <input id="resetConfirmPassword" name="confirmPassword" type="password" placeholder="Confirm your new password" required autocomplete="new-password"
                                       class="w-full px-sm py-[10px] pr-10 bg-surface-container-lowest border border-outline-variant rounded font-body-md text-body-md text-on-surface focus:outline-none focus:border-on-surface focus:ring-0 transition-colors duration-200" />
                                <button type="button" aria-label="Toggle password visibility" onclick="togglePasswordVisibility('resetConfirmPassword', this)"
                                        class="absolute right-sm top-1/2 -translate-y-1/2 text-secondary hover:text-on-surface transition-colors focus:outline-none">
                                    <span class="material-symbols-outlined text-[20px]">visibility_off</span>
                                </button>
                            </div>
                            <p id="resetPwMatchHelperText" class="font-label-sm text-label-sm text-error hidden flex items-center gap-xs mt-1">
                                <span class="material-symbols-outlined text-[14px]">error</span> Passwords do not match
                            </p>
                        </div>

                        <!-- Password Strength Checklist (the registration rules) - toggled by auth.js -->
                        <div id="resetPwChecklist" class="pw-checklist hidden">
                            <div id="resetPwCheck-length" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>At least 14 characters</span>
                            </div>
                            <div id="resetPwCheck-uppercase" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains an uppercase letter (A&ndash;Z)</span>
                            </div>
                            <div id="resetPwCheck-lowercase" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains a lowercase letter (a&ndash;z)</span>
                            </div>
                            <div id="resetPwCheck-number" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains at least 2 numbers (0&ndash;9)</span>
                            </div>
                            <div id="resetPwCheck-special" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Contains at least 2 special characters (!@#$%&hellip;)</span>
                            </div>
                            <div id="resetPwCheck-notCommon" class="pw-check-item">
                                <span class="material-symbols-outlined pw-check-icon">radio_button_unchecked</span>
                                <span>Not a commonly used password</span>
                            </div>
                        </div>

                        <!-- Submit -->
                        <div class="mt-xs">
                            <button id="resetSubmitBtn" type="submit"
                                    class="w-full bg-primary text-on-primary
                                    font-label-sm text-label-sm uppercase tracking-wider
                                    h-[48px] px-6 rounded-md flex justify-center items-center gap-2
                                    hover:bg-primary-container active:scale-[0.98]
                                    transition-all duration-200
                                    focus:outline-none focus:ring-2 focus:ring-primary
                                    focus:ring-offset-2 focus:ring-offset-surface-container-lowest
                                    shadow-sm">
                                <span
                                    class="material-symbols-outlined text-[20px]"
                                    style="font-variation-settings: 'FILL' 1;">lock_reset</span>
                                Reset Password
                            </button>
                        </div>
                    </form>

                    <!-- Footer: a real link, so the signed address is left behind -->
                    <div
                        class="mt-xl pt-lg border-t border-surface-variant text-center">
                        <p
                            class="font-body-md text-body-md text-secondary">
                            Remembered your password?
                            <a href="{{ route('login') }}"
                               class="text-on-surface font-semibold hover:underline focus:outline-none">
                                Back to Sign In
                            </a>
                        </p>
                    </div>
                </div><!-- /#resetCard -->
                @endif

            </section><!-- /#rightPanel -->
        </main>

        <script
        src="{{ asset('assets/js/auth.js') }}"></script>

        <script>
            // New (2026-12-29): a copy kept by the browser (Back button) is fetched again, so the server can sign out
            // a user who left the onboarding page this way (EnsureOnboarded).
            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    location.reload();
                }
            });
        </script>

        <script>
                                        /**
                                         * onRoleChange — Called when the Account Type dropdown changes.
                                         *
                                         * CONCEPT SEPARATION:
                                         *   roleId (role_id INT)        → System access level  (stored in users.role_id)
                                         *   employmentType (VARCHAR)    → HR contract status   (stored in users.employment_type)
                                         *
                                         * Rules:
                                         *   Staff (roleId=1)      → show & enable Employment Type (required)
                                         *   Supervisor (roleId=2) → hide & disable Employment Type (backend defaults to 'Permanent')
                                         */
                                        function onRoleChange(roleId) {
                                            var empDiv = document.getElementById('employmentTypeDiv');
                                            var durDiv = document.getElementById('internDurationDiv');
                                            var empSelect = document.getElementById('regEmploymentType');
                                            var durSelect = document.getElementById('regInternDuration');

                                            if (roleId === '1') { // Staff — show employment type
                                                empDiv.style.display = '';
                                                empSelect.disabled = false;
                                                empSelect.setAttribute('required', 'required');
                                            } else { // Supervisor (2) or unselected — hide and disable so value is never submitted
                                                empDiv.style.display = 'none';
                                                durDiv.style.display = 'none';
                                                empSelect.disabled = true;
                                                empSelect.removeAttribute('required');
                                                durSelect.disabled = true;
                                                durSelect.removeAttribute('required');
                                                empSelect.value = '';
                                                durSelect.value = '';
                                            }
                                        }

                                        /**
                                         * onEmploymentTypeChange — Called when Employment Type changes.
                                         * Shows Intern Duration only when "Intern" is selected.
                                         */
                                        function onEmploymentTypeChange(empType) {
                                            var durDiv = document.getElementById('internDurationDiv');
                                            var durSelect = document.getElementById('regInternDuration');

                                            if (empType === 'Intern') {
                                                durDiv.style.display = '';
                                                durSelect.disabled = false;
                                                durSelect.setAttribute('required', 'required');
                                            } else {
                                                durDiv.style.display = 'none';
                                                durSelect.disabled = true;
                                                durSelect.removeAttribute('required');
                                                durSelect.value = '';
                                            }
                                        }
        </script>

    </body>

</html>
