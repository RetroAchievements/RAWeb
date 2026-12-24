@props([
    'trigger' => '',
    'count' => 0,
    'notifications' => null, // Collection
    'link' => '', // FIXME unused?
    'class' => '',
    'title' => '',
])

<x-nav-dropdown
    :class="$class"
    dropdown-class="dropdown-menu-right dropdown-items-right"
    :title="__res('ticket')"
    :desktopHref="route('tickets.mine')"
>
    <x-slot name="trigger">
        <x-fas-ticket :class="$count ? 'icon-dot-gap' : ''" />
        @if ($count)
            <div class="{{ $notifications->contains('class', 'text-danger') ? 'text-danger' : 'text-amber-400 light:text-amber-600' }} absolute translate-x-3 -translate-y-1.5 text-[8px]">
                <x-fas-circle />
            </div>
        @endif
    </x-slot>
    @if ($notifications->isNotEmpty())
        @foreach($notifications as $notification)
            <x-dropdown-item :href="$notification['link']" :class="$notification['class'] ?? ''">
                {{ $notification['title'] }}
            </x-dropdown-item>
        @endforeach
    @else
        <div class="flex whitespace-nowrap text-muted px-3 py-2">{{ __('No open tickets or requests') }}</div>
    @endif
</x-nav-dropdown>
