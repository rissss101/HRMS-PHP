{{-- New on request (28 Dec 2026): shown on every admin page until this admin has saved a notification e-mail on My Profile. --}}
@php $reminderAdmin = app(\App\Services\AdminContext::class)->current(); @endphp
@if ($reminderAdmin?->exists && ($activePage ?? '') !== 'profile' && ! app(\App\Services\AdminProfileService::class)->hasNotificationEmail($reminderAdmin))
<div id="emailReminder" role="status" class="shrink-0 flex flex-wrap items-center gap-x-3 gap-y-2 px-4 sm:px-6 lg:px-8 py-2.5 bg-amber-50 border-b border-amber-200 text-sm text-amber-900">
    <span class="material-symbols-outlined icon-filled text-amber-600 text-[20px]" aria-hidden="true">notifications_active</span>
    <p class="flex-1 min-w-[14rem] hidden md:block">You do not receive security notifications yet. Set the email address for this admin account.</p>
    {{-- Phones: the same message in one short line --}}
    <p class="flex-1 min-w-0 md:hidden">No security e-mails yet.</p>
    <a href="{{ route('admin.profile') }}" class="adm-btn adm-btn-sm adm-btn-secondary">Set My Email</a>
</div>
@endif
