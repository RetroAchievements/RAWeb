<?php

declare(strict_types=1);

namespace App\Platform\Commands;

use App\Models\Event;
use App\Models\EventAchievement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillActiveEventAchievementRanges extends Command
{
    protected $signature = 'ra:platform:event:backfill-active-event-achievement-ranges';
    protected $description = 'Backfill the active_from/active_until columns on event_achievements table';

    public function handle(): void
    {
        $eventsWithActiveRanges = Event::query()
            ->whereNotNull('active_until')
            ->orWhereNotNull('active_from')
            ->get();

        foreach ($eventsWithActiveRanges as $rangedEvent) {
            $rangedEvent->achievements()
                ->whereNull('active_until')
                ->update(['active_until' => $rangedEvent->active_until]);

            $rangedEvent->achievements()
                ->whereNull('active_from')
                ->update(['active_from' => $rangedEvent->active_from]);
        }

        $this->info($eventsWithActiveRanges->count() . ' events processed.');
    }
}
