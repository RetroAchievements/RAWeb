<x-mail::message
    :categoryUrl="$categoryUrl"
    :categoryText="$categoryText"
>
Hello {{ $ticket->reporter->display_name }}!

You unlocked an achievement that you still have an open ticket for.

**Achievement:** {{ $achievement->title }}  
**Game:** {{ $game->title }}  
**System:** {{ $game->system->name }}

@if ($hasLogicChanged)
This achievement was updated after you opened your ticket. If it works for you now, please close the ticket with the button below. If something still seems wrong, [let the developer know on the ticket]({{ $replyUrl }}).
@else
If you reset the emulator, reloaded the game, or knowingly did something differently, please [tell the developer]({{ $replyUrl }}). If you misunderstood the requirements, or otherwise don't feel there was a problem with the achievement, you can close the ticket with the button below.
@endif

<x-mail::button :url="$noLongerAProblemUrl">
Close my ticket
</x-mail::button>

— Your friends at RetroAchievements.org
</x-mail::message>
