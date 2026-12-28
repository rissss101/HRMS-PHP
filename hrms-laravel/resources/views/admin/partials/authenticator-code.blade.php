{{-- The code field of the forms on My Profile (new, 28 Dec 2026). Needs $id; $codeLabel is optional. --}}
<div>
    <label for="{{ $id }}" class="block text-xs font-semibold text-gray-700 mb-1">{{ $codeLabel ?? 'Code from your authenticator app' }}</label>
    <input id="{{ $id }}" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" maxlength="7" required
           class="adm-input font-mono tracking-[0.3em] max-w-[11rem]" />
</div>
