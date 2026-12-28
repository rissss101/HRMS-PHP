{{-- New on request (2026-12-26), no Java equivalent: the code of an authenticator app and, the first time, the QR code that
     connects the app. Used by auth/index (activation and staff sign-in) and admin/login.
     Needs $authenticator (AuthenticatorService::signInForm or setUpForm, plus action and submit), $inputClass and $buttonClass. --}}
<p class="mb-5 px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-md text-sm text-gray-600 break-words">
    Account: <strong class="text-gray-900">{{ $authenticator['account'] }}</strong>
</p>

@if ($authenticator['setUp'])
<ol class="list-decimal pl-5 mb-5 flex flex-col gap-3 text-sm leading-relaxed text-gray-700">
    <li>Install <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong> on your phone.</li>
    <li>
        In the app, tap <strong>+</strong> and scan this QR code. In Microsoft Authenticator, choose <strong>Other account</strong> first.
        <img id="authenticatorQr" src="{{ $authenticator['qr'] }}" width="220" height="220"
             alt="QR code to scan with your authenticator app" class="block mx-auto my-3 border border-gray-200 rounded-md" />
        <details class="text-xs text-gray-600">
            <summary class="cursor-pointer font-semibold text-primary">Cannot scan the QR code?</summary>
            <p class="mt-2">In the app, choose to enter the key by hand and type this key:</p>
            <p id="authenticatorKey" class="mt-1 px-2 py-1.5 bg-gray-50 border border-gray-200 rounded font-mono text-sm text-gray-900 break-all select-all">{{ $authenticator['key'] }}</p>
            <p class="mt-2">Reading this on the phone that has the app? <a href="{{ $authenticator['uri'] }}" class="font-semibold text-primary hover:underline">Open it in the app</a></p>
        </details>
    </li>
    <li>Enter the 6-digit code the app shows. It changes every 30 seconds.</li>
</ol>
@endif

<form id="authenticatorForm" action="{{ $authenticator['action'] }}" method="POST" class="flex flex-col gap-4" novalidate>
    @csrf
    <div class="flex flex-col gap-1.5">
        <label for="authenticatorCode" class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Authenticator Code</label>
        <input id="authenticatorCode" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
               placeholder="000000" required {{ $authenticator['setUp'] ? '' : 'autofocus' }}
               class="{{ $inputClass }} text-center tracking-[0.5em] font-mono text-xl" />
    </div>
    <button type="submit" class="{{ $buttonClass }}">
        <span class="material-symbols-outlined text-[20px]" style="font-variation-settings: 'FILL' 1;">check_circle</span>
        {{ $authenticator['submit'] }}
    </button>
</form>

<script>
    // The apps show the code as "123 456": keep the digits of whatever is typed or pasted.
    document.getElementById('authenticatorCode').addEventListener('input', function () {
        const digits = this.value.replace(/\D/g, '').slice(0, 6);
        if (digits !== this.value) this.value = digits;
    });
</script>
