{{-- New on request (2026-12-21), not in Java. Needs $emp (with ->registration) and $returnUrl. --}}
<form method="POST" action="{{ route('admin.users.approve') }}" style="display:inline; margin:0">
    @csrf
    <input type="hidden" name="userId" value="{{ $emp->id }}" />
    <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
    <button type="submit"
            onclick="return confirm({{ \Illuminate\Support\Js::from(($emp->registration === 'CODE_SENT' ? 'Send a new activation code to ' : 'Approve the registration and send an activation code to ').$emp->email.'?') }});"
            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold
                   bg-emerald-50 text-emerald-700 border border-emerald-200
                   hover:bg-emerald-100 transition-colors cursor-pointer">
        <span class="material-symbols-outlined icon-filled text-[12px]">{{ $emp->registration === 'CODE_SENT' ? 'mail' : 'check_circle' }}</span>
        {{ $emp->registration === 'CODE_SENT' ? 'Resend Code' : 'Approve' }}
    </button>
</form>
