@props([
    'count' => 0,
    'notifications' => null, // Collection
    'class' => '',
])

<x-nav-dropdown
    :class="$class"
    dropdown-class="dropdown-menu-right dropdown-items-right"
    :title="__res('message')"
    :desktopHref="route('message-thread.index')"
>
    <x-slot name="trigger">
        <x-fas-envelope :class="$count ? 'icon-dot-gap' : ''" />
        @if ($count)
            <div class="text-danger absolute translate-x-3 -translate-y-1.5 text-[8px]">
                <x-fas-circle />
            </div>
        @endif
    </x-slot>

    @if ($notifications->isNotEmpty())
        @foreach ($notifications as $notification)
            <x-dropdown-item :href="$notification['link']" :class="$notification['class'] ?? ''">
                {{ $notification['title'] }}
            </x-dropdown-item>
        @endforeach
    @else
        <div class="flex whitespace-nowrap text-muted px-3 py-2">{{ __('No new messages') }}</div>
    @endif
</x-nav-dropdown>
