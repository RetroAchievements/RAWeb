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
            $ids = $raEvent->achievements()
                ->where(function ($query) use ($raEvent) {
                    $query->whereNull('active_until');

                    $oldDate = $raEvent->getOriginal('active_until');
                    if ($oldDate != null) {
                        $query->orWhere('active_until', '>=', $oldDate);
                    }
                })
                ->pluck('event_achievements.id')
                ->toArray();

            if (!empty($ids)) {
                EventAchievement::whereIn('id', $ids)
                    ->update(['active_until' => $raEvent->active_until]);
                $updatedEventAchievementIds = array_merge($updatedEventAchievementIds, $ids);
            }
        }

        if ($raEvent->wasChanged('active_from')) {
            $ids = $raEvent->achievements()
                ->where(function ($query) use ($raEvent) {
                    $query->whereNull('active_from');

                    $oldDate = $raEvent->getOriginal('active_from');
                    if ($oldDate != null) {
                        $query->orWhere('active_from', '<=', $oldDate);
                    }
                })
                ->pluck('event_achievements.id')
                ->toArray();

            if (!empty($ids)) {
                EventAchievement::whereIn('id', $ids)
                    ->update(['active_from' => $raEvent->active_from]);
                $updatedEventAchievementIds = array_merge($updatedEventAchievementIds, $ids);
            }
        }

        foreach ($updatedEventAchievementIds as $updatedId) {
            dispatch(new BackfillEventAchievementUnlocksJob($updatedId, $raEvent->legacy_game_id))
                ->onQueue('event-backfill');
        }
    }
}
