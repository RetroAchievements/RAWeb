<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Event;
use App\Models\EventAchievement;
use App\Platform\Jobs\BackfillEventAchievementUnlocksJob;

class EventObserver
{
    public function saved(Event $raEvent): void
    {
        $updatedEventAchievementIds = [];

        if ($raEvent->wasChanged('active_until')) {
            $oldDate = $raEvent->getOriginal('active_until');

            $ids = $raEvent->achievements()
                ->where(function ($query) use ($oldDate) {
                    // Always update null values
                    $query->whereNull('active_until');

                    // Only update non-null values if they match the old value or are less restrictive than the new value
                    if ($oldDate != null) {
                        $query->orWhere('active_until', '>=', $oldDate);
                    }
                })
                ->pluck('event_achievements.active_until', 'event_achievements.id')
                ->toArray();

            if (!empty($ids)) {
                EventAchievement::whereIn('id', array_keys($ids))
                    ->update(['active_until' => $raEvent->active_until]);

                // If the bounds allow more unlocks to be eligible, we need to recalculate them.
                // If $oldDate is null, all unlocks were previously eligible.
                if ($oldDate != null) {
                    foreach ($ids as $id => $active_until) {
                        if ($active_until != null && ($raEvent->active_until == null || $active_until < $raEvent->active_until)) {
                            $updatedEventAchievementIds[] = $id;
                        }
                    }
                }
            }
        }

        if ($raEvent->wasChanged('active_from')) {
            $oldDate = $raEvent->getOriginal('active_from');

            $ids = $raEvent->achievements()
                ->where(function ($query) use ($oldDate) {
                    // Always update null values
                    $query->whereNull('active_from');

                    // Only update non-null values if they match the old value or are less restrictive than the new value
                    if ($oldDate != null) {
                        $query->orWhere('active_from', '<=', $oldDate);
                    }
                })
                ->pluck('event_achievements.active_from', 'event_achievements.id')
                ->toArray();

            if (!empty($ids)) {
                EventAchievement::whereIn('id', array_keys($ids))
                    ->update(['active_from' => $raEvent->active_from]);

                // If the bounds allow more unlocks to be eligible, we need to recalculate them.
                // If $oldDate is null, all unlocks were previously eligible.
                if ($oldDate != null) {
                    foreach ($ids as $id => $active_from) {
                        if ($active_from != null && ($raEvent->active_from == null || $active_from > $raEvent->active_from)) {
                            $updatedEventAchievementIds[] = $id;
                        }
                    }
                }
            }
        }

        foreach (array_unique($updatedEventAchievementIds) as $updatedId) {
            dispatch(new BackfillEventAchievementUnlocksJob($updatedId, $raEvent->legacy_game_id))
                ->onQueue('event-backfill');
        }
    }
}
