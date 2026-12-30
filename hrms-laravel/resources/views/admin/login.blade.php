{{-- Replaces: hrms-java/HRMS/web/admin/login.jsp. Also the second step (new on request, 2026-12-26): the authenticator code. --}}
@php
    $toastMsg = $errorMsg ?? $messageMsg;
    $toastType = $errorMsg !== null ? 'error' : 'success';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Sign In — Glosev HRMS</title>
    <meta name="description" content="Glosev HRMS Application Admin Portal — restricted access." />
    <meta name="robots" content="noindex, nofollow" />

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" />

    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script src="{{ asset('assets/js/tailwind-config.js') }}"></script>

    <style>
        body { font-family: 'Inter', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .icon-filled { font-variation-settings: 'FILL' 1, 'wght' 400; }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(20px) scale(0.98); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }
        .card-in { animation: cardIn 0.5s cubic-bezier(0.22, 1, 0.36, 1) both; }

        @keyframes toastIn { from { opacity:0; transform:translateX(20px); } to { opacity:1; transform:translateX(0); } }
        .toast-in { animation: toastIn 0.3s cubic-bezier(0.22, 1, 0.36, 1) both; }

        /* Soft red glow on submit button hover */
        .btn-primary:hover { box-shadow: 0 4px 20px rgba(183,19,26,0.25); }
    </style>
    {{-- Phone layout only (everything in it is inside a max-width: 767px media query) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
</head>
<body class="min-h-screen bg-slate-50 flex items-center justify-center p-4">

    <!-- ── Toast ─────────────────────────────────────────────────────────── -->
    @if ($toastMsg !== null)
    <div id="adminToast"
         class="toast-in fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-md border text-sm font-medium max-w-sm
                {{ $toastType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}"
         role="alert">
        <span class="material-symbols-outlined icon-filled text-base flex-shrink-0">
            {{ $toastType === 'error' ? 'error' : 'check_circle' }}
        </span>
        {{ $toastMsg }}
    </div>
    @endif

    <!-- ── Card ─────────────────────────────────────────────────────────── -->
    <div class="card-in w-full max-w-md bg-white border border-gray-200 rounded-2xl shadow-lg overflow-hidden" role="main">

        <!-- Red header band -->
        <div class="bg-primary px-8 pt-8 pb-7">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center flex-shrink-0">
                    <span class="material-symbols-outlined icon-filled text-white text-[22px]">admin_panel_settings</span>
                </div>
                <div>
                    <p class="text-white font-bold text-base leading-tight">Glosev HRMS</p>
                    <p class="text-red-200 text-xs mt-0.5">Application Admin Portal</p>
                </div>
            </div>
            @if ($authenticator !== null)
            <h1 class="text-2xl font-extrabold text-white tracking-tight">{{ $authenticator['setUp'] ? 'Set Up Your Authenticator' : 'Enter Your Code' }}</h1>
            <p class="text-red-200 text-sm mt-1.5 leading-snug">
                {{ $authenticator['setUp']
                    ? 'Connect an authenticator app to your account. You will need its code each time you sign in.'
                    : 'Open your authenticator app and enter the 6-digit code for Glosev HRMS Admin.' }}
            </p>
            @else
            <h1 class="text-2xl font-extrabold text-white tracking-tight">Admin Sign In</h1>
            <p class="text-red-200 text-sm mt-1.5 leading-snug">Restricted to authorised system administrators only.</p>
            @endif
        </div>

        <!-- Form body -->
        <div class="px-8 py-7">
            @if ($authenticator !== null)
            @include('auth._authenticator', [
                'inputClass' => 'w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-gray-900 placeholder-gray-400
                                 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all',
                'buttonClass' => 'btn-primary w-full flex items-center justify-center gap-2 px-4 py-3.5 bg-primary hover:bg-red-700
                                  text-white text-sm font-bold rounded-xl transition-all cursor-pointer',
            ])
            @else
            <form id="adminLoginForm"
                  method="POST"
                  action="{{ route('admin.login.submit') }}"
                  novalidate>
                @csrf
                <input type="hidden" name="action" value="login" />

                <!-- Username -->
                <div class="mb-5">
                    <label for="adminUsername" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                        Username
                    </label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-[18px] pointer-events-none">person</span>
                        <input type="text"
                               id="adminUsername"
                               name="username"
                               placeholder="Enter admin username"
                               autocomplete="username"
                               required
                               autofocus
                               class="w-full pl-10 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400
                                      outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all" />
                    </div>
                </div>

                <!-- Password -->
                <div class="mb-6">
                    <label for="adminPassword" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                        Password
                    </label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-[18px] pointer-events-none">lock</span>
                        <input type="password"
                               id="adminPassword"
                               name="password"
                               placeholder="Enter admin password"
                               autocomplete="current-password"
                               required
                               class="w-full pl-10 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400
                                      outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 transition-all" />
                    </div>
                </div>

                <!-- Submit -->
                <button type="submit"
                        id="adminLoginBtn"
                        class="btn-primary w-full flex items-center justify-center gap-2 px-4 py-3.5 bg-primary hover:bg-red-700
                               text-white text-sm font-bold rounded-xl transition-all cursor-pointer">
                    <span class="material-symbols-outlined icon-filled text-[18px]">login</span>
                    Sign In to Admin Portal
                </button>
            </form>
            @endif

            <!-- Security notice -->
            <div class="mt-5 flex items-start gap-2.5 px-3 py-3 bg-gray-50 border border-gray-100 rounded-xl">
                <span class="material-symbols-outlined icon-filled text-gray-400 text-[16px] mt-px flex-shrink-0">shield</span>
                <p class="text-xs text-gray-400 leading-snug">
                    This is a restricted area. All access attempts are logged and monitored.
                </p>
            </div>

            <!-- Back link -->
            <div class="mt-5 text-center">
                @if ($authenticator !== null)
                <a href="{{ route('admin.login') }}"
                   class="text-xs text-gray-400 hover:text-primary no-underline transition-colors">
                    ← Back to Admin Sign In
                </a>
                @else
                <a href="{{ route('login') }}"
                   class="text-xs text-gray-400 hover:text-primary no-underline transition-colors">
                    ← Back to Staff Login
                </a>
                @endif
            </div>
        </div>

    </div><!-- /card -->

    <script>
        // Auto-dismiss toast after 5s
        const toast = document.getElementById('adminToast');
        if (toast) {
            setTimeout(() => {
                toast.style.transition = 'opacity 0.35s, transform 0.35s';
                toast.style.opacity = '0';
                toast.style.transform = 'translateX(20px)';
                setTimeout(() => toast.remove(), 350);
            }, 5000);
        }

        // Prevent double-submit
        document.querySelector('#adminLoginForm, #authenticatorForm').addEventListener('submit', function () {
            const btn = this.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = `
                <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                Signing in…`;
        });
    </script>
</body>
</html>
