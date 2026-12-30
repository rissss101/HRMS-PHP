{{-- New on request (2026-12-30): marks the page with the account it was drawn for; session-guard.js blocks the tab
     when the browser has since signed in as someone else or signed out (another tab or window). Signed-out pages skip it. --}}
@php($sessionGuard = app(\App\Services\SessionIdentity::class))
@php($sessionGuardAccount = $sessionGuard->account())
@if ($sessionGuardAccount['home'] !== null)
<meta name="hrms-account" content="{{ $sessionGuard->marker($sessionGuardAccount) }}" data-check="{{ route('session.identity') }}" />
<script src="{{ asset('assets/js/session-guard.js') }}" defer></script>
@endif
