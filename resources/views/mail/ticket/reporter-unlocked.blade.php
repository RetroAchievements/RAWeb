<x-mail::message
    :categoryUrl="$categoryUrl"
    :categoryText="$categoryText"
>
Hello {{ $ticket->reporter->display_name }}!

You unlocked an achievement that you still have an open ticket for.

**Achievement:** {{ $achievement->title }}  
**Game:** {{ $game->title }}  
**System:** {{ $game->system->name }}

If everything is working now, please close your ticket using the button below.

<x-mail::button :url="$noLongerAProblemUrl">
Close my ticket
</x-mail::button>

If you had to work around an issue to unlock the achievement, [let the developer know on the ticket]({{ $replyUrl }}).

— Your friends at RetroAchievements.org
</x-mail::message>
