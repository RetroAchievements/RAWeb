<?php

declare(strict_types=1);

use App\Platform\Actions\UpsertGameCoreAchievementSetFromLegacyFlagsAction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('given an existing base achievement set and a stale game model, preserves the base set player counts', function () {
    // Arrange
    $game = $this->seedGame(achievements: 2, withHash: false);
    $baseSet = $game->achievementSets()->first();
    $baseSet->forceFill(['players_total' => 7, 'players_hardcore' => 3])->save();
    $game->forceFill(['players_total' => 1, 'players_hardcore' => 1]); // we're simulating an unsaved & stale in-memory model

    // Act
    (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($game);

    // Assert
    $baseSet->refresh();
    expect($baseSet->players_total)->toEqual(7);
    expect($baseSet->players_hardcore)->toEqual(3);
    expect($baseSet->achievements_published)->toEqual(2);
});
