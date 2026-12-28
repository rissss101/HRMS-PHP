{{-- Why a form on My Profile was refused, inside that form (new, 28 Dec 2026). Needs $form and $formError. --}}
@if (($formError['form'] ?? null) === $form)
<p role="alert" class="flex items-start gap-2 px-3 py-2.5 rounded-lg border border-red-200 bg-red-50 text-xs font-medium text-red-800" data-profile-error>
    <span class="material-symbols-outlined icon-filled text-[16px] text-red-600 shrink-0" aria-hidden="true">error</span>{{ $formError['text'] }}
</p>
@endif
