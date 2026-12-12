<?php

declare(strict_types=1);

use App\Models\Achievement;
use App\Models\PlayerAchievement;
use App\Models\PlayerGame;
use App\Models\User;
use App\Platform\Jobs\UpdateGameAchievementsMetricsJob;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('given unlock recalculation is disabled, computes percentages from stored unlock counts', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 5]);
    foreach (User::factory()->count(2)->create() as $user) {
        PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'achievements_unlocked' => 1,
            'achievements_unlocked_hardcore' => 1,
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $user->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => now(),
            'unlocked_hardcore_at' => now(),
        ]);
    }
    $game->forceFill(['players_total' => 2, 'players_hardcore' => 2])->save();
    $achievement->forceFill(['unlocks_total' => 1, 'unlocks_hardcore' => 1])->save(); // intentionally diverge from the two real player unlocks

    // Act
    (new UpdateGameAchievementsMetricsJob($game->id, shouldRecalculateAchievementUnlockCounts: false))->handle();

    // Assert
    $achievement->refresh();
    expect($achievement->unlocks_total)->toEqual(1);
    expect($achievement->unlocks_hardcore)->toEqual(1);
    expect($achievement->unlock_percentage)->toEqual(0.5);
    expect($achievement->unlock_hardcore_percentage)->toEqual(0.5);
});

it('given default options, recounts unlocks from player achievements', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 5]);
    foreach (User::factory()->count(2)->create() as $user) {
        PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'achievements_unlocked' => 1,
            'achievements_unlocked_hardcore' => 1,
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $user->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => now(),
            'unlocked_hardcore_at' => now(),
        ]);
    }
    $game->forceFill(['players_total' => 2, 'players_hardcore' => 2])->save();
    $achievement->forceFill(['unlocks_total' => 1, 'unlocks_hardcore' => 1])->save();

    // Act
    (new UpdateGameAchievementsMetricsJob($game->id))->handle();

    // Assert
    $achievement->refresh();
    expect($achievement->unlocks_total)->toEqual(2);
    expect($achievement->unlocks_hardcore)->toEqual(2);
    expect($achievement->unlock_percentage)->toEqual(1.0);
    expect($achievement->unlock_hardcore_percentage)->toEqual(1.0);
});
