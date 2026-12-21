{{-- Replaces: hrms-java/HRMS/web/components/navbar.jsp --}}
@php
    $navUser = auth('web')->user();
    $navRole = $navUser?->roleName() ?? 'Staff';
    $navDept = $navUser?->sessionDepartment();

    if (in_array(strtolower($navRole), ['ceo', 'boss', 'ceo/boss'], true)) {
        $displayDepartment = 'Management';
    } else {
        $displayDepartment = trim((string) $navDept) !== '' ? $navDept : 'General';
    }

    $navIsSupervisor = in_array(strtolower($navRole), ['supervisor', 'hod'], true);
    $navIsHR = strcasecmp($navRole, 'HR') === 0 || strcasecmp((string) $navDept, 'HR') === 0;
    $navRoleBadgeCss = strcasecmp($displayDepartment, 'Management') === 0 || $navIsSupervisor
        ? 'supervisor' : ($navIsHR ? 'hr' : 'staff');

    $navUnreadCount = 0;
    $navNotifications = collect();
    if ($navUser) {
        $navNotificationService = app(\App\Services\NotificationService::class);
        $navUnreadCount = $navNotificationService->unreadCount($navUser->id);
        $navNotifications = $navNotificationService->recent($navUser->id, 15);
    }
@endphp
<header class="glosev-topbar border-b border-gray-200" id="topbar">
    <button id="sidebarToggle" class="md:hidden p-xs mr-sm rounded text-secondary hover:text-on-surface hover:bg-surface-container-low transition-colors focus:outline-none"
            aria-label="Open navigation sidebar" onclick="toggleSidebar()">
        <span class="material-symbols-outlined">menu</span>
    </button>

    <nav class="hidden md:flex items-center gap-xs text-body-md text-secondary" aria-label="Breadcrumb">
        <span class="material-symbols-outlined text-[16px]">home</span>
        <span aria-hidden="true">/</span>
        <span class="text-on-surface font-semibold">{{ !empty($pageTitle) ? $pageTitle : 'Dashboard' }}</span>
    </nav>

    <div class="flex items-center gap-md ml-auto">
        <span class="hidden lg:block text-body-md text-secondary">{{ now()->format('l, j F Y') }}</span>

        <div class="relative" id="notificationDropdownContainer">
            <button type="button" id="notificationBellBtn"
                    onclick="toggleNotificationPanel(event)"
                    class="relative p-2 rounded-full text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    aria-label="Notifications" title="Notifications">
                <span class="material-symbols-outlined text-[22px] align-middle">notifications</span>
                @if ($navUnreadCount > 0)
                <span id="notificationRedDot" class="bg-red-500 absolute top-0 right-0 rounded-full h-2 w-2 ring-2 ring-white" title="{{ $navUnreadCount }} unread notification(s)"></span>
                @endif
            </button>

            <div id="notificationDropdownPanel"
                 class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-xl shadow-xl border border-slate-200 z-50 overflow-hidden">
                <div class="flex items-center justify-between px-4 py-3 bg-slate-50 border-b border-slate-200">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[18px] text-indigo-600">notifications_active</span>
                        <h3 class="text-sm font-bold text-slate-800">Notifications</h3>
                        @if ($navUnreadCount > 0)
                        <span id="notificationUnreadBadge" class="px-2 py-0.5 text-[11px] font-semibold bg-red-100 text-red-700 rounded-full">{{ $navUnreadCount }} new</span>
                        @endif
                    </div>
                    <button type="button" onclick="markAllNotificationsRead()"
                            class="text-xs font-medium text-indigo-600 hover:text-indigo-800 transition-colors">
                        Mark all read
                    </button>
                </div>

                <div class="max-h-80 overflow-y-auto divide-y divide-slate-100" id="notificationListBody">
                    @forelse ($navNotifications as $notif)
                    @php
                        $isUnread = ! $notif->is_read;
                        $nType = (string) $notif->type;
                        [$iconName, $iconColor] = match (true) {
                            str_contains($nType, 'APPROVED') => ['check_circle', 'text-emerald-600 bg-emerald-50'],
                            str_contains($nType, 'REJECTED') => ['cancel', 'text-red-600 bg-red-50'],
                            str_contains($nType, 'REMINDER') => ['warning', 'text-amber-600 bg-amber-50'],
                            str_contains($nType, 'SUBMITTED') => ['send', 'text-blue-600 bg-blue-50'],
                            default => ['info', 'text-indigo-600 bg-indigo-50'],
                        };
                    @endphp
                    <div class="px-4 py-3 hover:bg-slate-50 transition-colors flex items-start gap-3 {{ $isUnread ? 'bg-indigo-50/40' : '' }}"
                         data-notif-id="{{ $notif->id }}">
                        <div class="p-1.5 rounded-lg flex-shrink-0 mt-0.5 {{ $iconColor }}">
                            <span class="material-symbols-outlined text-[18px] block">{{ $iconName }}</span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-bold text-slate-800 truncate">{{ $notif->title }}</p>
                                @if ($isUnread)
                                <span class="notif-item-dot h-2 w-2 rounded-full bg-indigo-600 flex-shrink-0"></span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-600 mt-0.5 leading-relaxed break-words">{{ $notif->message }}</p>
                            <p class="text-[10px] text-slate-400 mt-1">{{ $notif->created_at?->format('d M Y, h:i A') }}</p>
                        </div>
                    </div>
                    @empty
                    <div class="px-4 py-8 text-center text-slate-400">
                        <span class="material-symbols-outlined text-3xl mb-1 block text-slate-300">notifications_off</span>
                        <p class="text-xs font-medium">No notifications yet</p>
                    </div>
                    @endforelse
                </div>
            </div>
        </div>

        <span class="role-badge {{ $navRoleBadgeCss }}" aria-label="Department: {{ $displayDepartment }}">
            {{ $displayDepartment }}
        </span>

        <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" id="logoutBtn"
           class="flex items-center gap-xs px-sm py-[6px] rounded-lg text-body-md font-semibold text-secondary border border-outline-variant hover:bg-error-container hover:text-on-error-container hover:border-transparent transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-error"
           title="Log out of Glosev HRMS">
            <span class="material-symbols-outlined text-[16px]">logout</span>
            <span class="hidden sm:inline">Log Out</span>
        </button>
        </form>
    </div>
</header>
<script src="{{ asset('assets/js/mobile-nav.js') }}"></script>
<script>
    function toggleNotificationPanel(event) {
        if (event) event.stopPropagation();
        var panel = document.getElementById('notificationDropdownPanel');
        if (!panel) return;
        var isHidden = panel.classList.contains('hidden');
        if (isHidden) {
            panel.classList.remove('hidden');
            var redDot = document.getElementById('notificationRedDot');
            if (redDot) {
                markAllNotificationsRead();
            }
        } else {
            panel.classList.add('hidden');
        }
    }

    function markAllNotificationsRead() {
        fetch('{{ route('notifications.markRead') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
        }).then(function(res) {
            if (res.ok) {
                var redDot = document.getElementById('notificationRedDot');
                if (redDot) redDot.style.display = 'none';
                var badge = document.getElementById('notificationUnreadBadge');
                if (badge) badge.style.display = 'none';
                var itemDots = document.querySelectorAll('.notif-item-dot');
                for (var i = 0; i < itemDots.length; i++) {
                    itemDots[i].style.display = 'none';
                }
            }
        }).catch(function(err) {
            console.error('Error marking notifications read:', err);
        });
    }

    document.addEventListener('click', function(e) {
        var container = document.getElementById('notificationDropdownContainer');
        var panel = document.getElementById('notificationDropdownPanel');
        if (container && panel && !container.contains(e.target)) {
            panel.classList.add('hidden');
        }
    });
</script>
