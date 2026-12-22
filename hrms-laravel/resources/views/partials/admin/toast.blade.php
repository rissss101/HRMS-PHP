{{-- Result message after an admin action (?success= / ?error=). Needs $toastMsg (string|null) and $toastType ('success'|'error'). --}}
@if ($toastMsg !== null && $toastMsg !== '')
<div id="adminToast" role="alert"
     class="toast-animate fixed top-4 right-4 z-50 flex items-start gap-3 pl-4 pr-2 py-3 rounded-xl shadow-lg border bg-white text-sm max-w-md
            {{ $toastType === 'error' ? 'border-red-200' : 'border-emerald-200' }}">
    <span class="material-symbols-outlined icon-filled text-[20px] flex-shrink-0 {{ $toastType === 'error' ? 'text-red-600' : 'text-emerald-600' }}">
        {{ $toastType === 'error' ? 'error' : 'check_circle' }}
    </span>
    <p class="flex-1 text-gray-800 leading-snug pt-0.5">{{ $toastMsg }}</p>
    <button type="button" onclick="this.parentElement.remove()" class="p-1 rounded text-gray-400 hover:text-gray-600 hover:bg-gray-100 cursor-pointer" aria-label="Dismiss">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
<script>
    setTimeout(function () {
        var t = document.getElementById('adminToast');
        if (!t) return;
        t.style.transition = 'opacity 0.3s';
        t.style.opacity = '0';
        setTimeout(function () { t.remove(); }, 300);
    }, 6000);
</script>
@endif
