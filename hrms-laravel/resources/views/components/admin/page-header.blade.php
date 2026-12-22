{{-- Title row of an admin page, in the style of Manage Leave / Global History / Performance: a red icon, an extrabold title,
     a short explanation, and optional buttons on the right. --}}
@props(['title', 'subtitle' => null, 'icon' => null])
<div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between mb-6">
    <div class="min-w-0">
        <div class="flex items-center gap-2">
            @if ($icon)
            <span class="material-symbols-outlined icon-filled text-primary text-[24px]" aria-hidden="true">{{ $icon }}</span>
            @endif
            <h1 class="text-xl font-extrabold text-gray-900 tracking-tight">{{ $title }}</h1>
        </div>
        @if ($subtitle)
        <p class="mt-1 text-xs text-gray-500 max-w-3xl">{{ $subtitle }}</p>
        @endif
    </div>
    @if (trim($slot) !== '')
    <div class="flex flex-wrap items-center gap-2 shrink-0">{{ $slot }}</div>
    @endif
</div>
