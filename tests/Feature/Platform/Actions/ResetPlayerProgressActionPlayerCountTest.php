<?php

declare(strict_types=1);

use App\Models\Achievement;
use App\Models\PlayerAchievement;
use App\Models\PlayerGame;
use App\Models\User;
use App\Platform\Actions\ResetPlayerProgressAction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('given a full progress reset, recalculates player counts for games with demoted achievements', function () {
    // Arrange
    $user = User::factory()->create();
    $game = $this->seedGame(withHash: false);
    $demotedAchievement = Achievement::factory()->create(['game_id' => $game->id, 'is_promoted' => false]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $demotedAchievement->id,
        'unlocked_at' => now(),
    ]);
    PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 1,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $game->forceFill(['players_total' => 1, 'players_hardcore' => 0])->save();

    // Act
    (new ResetPlayerProgressAction())->execute($user);

    // Assert
    $game->refresh();
    expect($game->players_total)->toEqual(0);
    expect($game->players_hardcore)->toEqual(0);
});
