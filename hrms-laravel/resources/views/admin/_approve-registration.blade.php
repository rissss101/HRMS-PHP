{{-- New on request (2026-12-21), not in Java. Needs $emp (with ->registration) and $returnUrl. --}}
<form method="POST" action="{{ route('admin.users.approve') }}" class="inline m-0">
    @csrf
    <input type="hidden" name="userId" value="{{ $emp->id }}" />
    <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
    @if ($emp->registration === 'LINK_SENT')
    <button type="submit" class="adm-btn adm-btn-sm adm-btn-secondary"
            onclick="return confirm({{ \Illuminate\Support\Js::from('Send a new activation link to '.$emp->email.'? The old link stops working.') }});">
        <span class="material-symbols-outlined text-[16px]">forward_to_inbox</span>
        Resend Link
    </button>
    @else
    <button type="submit" class="adm-btn adm-btn-sm adm-btn-success"
            onclick="return confirm({{ \Illuminate\Support\Js::from('Approve the registration and send an activation link to '.$emp->email.'?') }});">
        <span class="material-symbols-outlined text-[16px]">check</span>
        Approve
    </button>
    @endif
</form>
