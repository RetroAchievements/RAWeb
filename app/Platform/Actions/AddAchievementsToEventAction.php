<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Achievement;
use App\Models\Event;
use App\Models\EventAchievement;
use App\Platform\Jobs\UpdateGameMetricsJob;

class AddAchievementsToEventAction
{
    public function execute(Event $event, int $numberOfAchievements, int $user_id): void
    {
        $displayOrder = $event->achievements->max('achievement.order_column') ?? 0;

        // create the number of requested achievements
        for ($i = 0; $i < $numberOfAchievements; $i++) {
            $displayOrder++;

            $achievement = Achievement::create([
                'title' => 'Placeholder',
                'description' => 'TBD',
                'trigger_definition' => '0=1',
                'points' => 1,
                'is_promoted' => true,
                'game_id' => $event->legacyGame->id,
                'user_id' => $user_id,
                'image_name' => '00000',
                'order_column' => $displayOrder,
            ]);

            EventAchievement::create([
                'achievement_id' => $achievement->id,
                'active_from' => $event->active_from,
                'active_until' => $event->active_until,
            ]);
        }

        // update metrics and sync to game_achievement_set
        dispatch(new UpdateGameMetricsJob($event->legacyGame->id))->onQueue('game-metrics');
    }
}
