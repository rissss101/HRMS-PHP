{{-- New on request (2026-12-22): switches User Management between its two views, each with its own clean address. --}}
<nav class="inline-flex p-1 mb-6 bg-gray-100 border border-gray-200 rounded-xl" aria-label="User Management views" id="userViewSwitch">
    @foreach ([
        ['accounts', 'Accounts', 'group', route('admin.users.index')],
        ['structure', 'Reporting Structure', 'account_tree', route('admin.users.structure')],
    ] as [$key, $label, $icon, $href])
    <a href="{{ $href }}" id="view-{{ $key }}"
       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-bold no-underline transition-colors {{ $key === $current ? 'bg-white text-primary shadow-sm' : 'text-gray-600 hover:text-gray-900' }}"
       @if ($key === $current) aria-current="page" @endif>
        <span class="material-symbols-outlined {{ $key === $current ? 'icon-filled' : '' }} text-[18px]">{{ $icon }}</span>{{ $label }}
    </a>
    @endforeach
</nav>
