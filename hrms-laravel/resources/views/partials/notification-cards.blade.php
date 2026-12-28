{{--
    Restyled on request (28 Dec 2026). Replaces the yellow boxes of hrms-java/HRMS/web/dashboard.jsp and profile.jsp, which
    showed a warning sign and "Update Profile" for every message.
    Needs $unreadNotifs. A card stays until it is closed or the person signs in again (NotificationService::clearShown).
--}}
@if ($unreadNotifs->isNotEmpty())
<section id="notificationCards" aria-label="New notifications" class="mb-6 space-y-3">
    @foreach ($unreadNotifs as $n)
    @php
        [$icon, $tone] = $n->look();
        $link = $n->link();
        $link = $link && ! request()->routeIs($link[0]) ? $link : null; // no link to the page you are on
    @endphp
    <div id="notif-{{ $n->id }}" data-id="{{ $n->id }}" class="flex items-start gap-3 sm:gap-4 bg-white border border-slate-200 rounded-xl shadow-sm p-4 transition-opacity duration-300">
        <span class="material-symbols-outlined text-[22px] p-2 rounded-lg shrink-0 {{ $tone }}" style="font-variation-settings:'FILL' 1;" aria-hidden="true">{{ $icon }}</span>
        <div class="flex-1 min-w-0 sm:flex sm:items-center sm:gap-4">
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-slate-900">{{ $n->title }}</p>
                <p class="text-sm text-slate-600 mt-0.5 break-words">{{ $n->message }}</p>
                <p class="text-xs text-slate-500 mt-1">{{ $n->created_at?->format('d M Y, h:i A') }}</p>
            </div>
            @if ($link)
            <a href="{{ route($link[0]) }}" class="inline-block mt-3 sm:mt-0 shrink-0 px-3 py-1.5 rounded-lg border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition-colors">{{ $link[1] }}</a>
            @endif
        </div>
        <button type="button" onclick="dismissNotification({{ $n->id }})" aria-label="Close notification" title="Close"
                class="appearance-none shrink-0 p-1 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors">
            <span class="material-symbols-outlined text-[20px] block" aria-hidden="true">close</span>
        </button>
    </div>
    @endforeach
</section>
<script>
    function dismissNotification(id) {
        const card = document.getElementById('notif-' + id);
        if (card) {
            card.style.opacity = '0';
            setTimeout(function () {
                card.remove();
                const list = document.getElementById('notificationCards');
                if (list && !list.querySelector('[data-id]')) list.remove();
            }, 300);
        }

        fetch(@json(route('notifications.acknowledge')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: 'id=' + id
        }).catch(err => console.error('Failed to acknowledge notification', err));
    }
</script>
@endif
