<?php

declare(strict_types=1);

use App\Platform\Actions\AdjustGamePlayerCountsAction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('given a negative delta larger than the stored count, clamps player counts at zero', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 2, 'players_hardcore' => 1])->save();

    // Act
    (new AdjustGamePlayerCountsAction())->execute($game->id, -5, -3);

    // Assert
    $game->refresh();
    $coreSet = $game->achievementSets()->first();
    expect($game->players_total)->toBe(0);
    expect($game->players_hardcore)->toBe(0);
    expect($coreSet->players_total)->toBe(0);
    expect($coreSet->players_hardcore)->toBe(0);
});

it('given a zero delta, syncs the base achievement set without touching the game timestamp', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 7, 'players_hardcore' => 3])->save();
    $originalUpdatedAt = $game->fresh()->updated_at;
    $coreSet = $game->achievementSets()->first();
    $coreSet->forceFill(['players_total' => 1, 'players_hardcore' => 9])->save();
    $this->travel(5)->minutes();

    // Act
    (new AdjustGamePlayerCountsAction())->execute($game->id, 0, 0);

    // Assert
    $game->refresh();
    $coreSet->refresh();
    expect($game->players_total)->toBe(7);
    expect($game->players_hardcore)->toBe(3);
    expect($game->updated_at->equalTo($originalUpdatedAt))->toBeTrue();
    expect($coreSet->players_total)->toBe(7);
    expect($coreSet->players_hardcore)->toBe(3);
});
