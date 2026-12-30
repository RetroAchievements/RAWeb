<?php

declare(strict_types=1);

use App\Models\PlayerGame;
use App\Models\UnrankedUser;
use App\Models\User;
use App\Platform\Actions\UpdatePlayerGameUnlockCountsAction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

it('given a ranked player earns their first softcore unlock, increments total players only', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 0;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    $playerGame->refresh();
    expect($hasPlayerCountChanged)->toBeTrue();
    expect($game->players_total)->toEqual(4);
    expect($game->players_hardcore)->toEqual(1);
    expect($playerGame->achievements_unlocked)->toEqual(1);
    expect($playerGame->achievements_unlocked_hardcore)->toEqual(0);
});

it('given a ranked player earns their first hardcore unlock, increments total and hardcore players', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 1;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeTrue();
    expect($game->players_total)->toEqual(4);
    expect($game->players_hardcore)->toEqual(2);
});

it('given a player with softcore unlocks earns their first hardcore unlock, increments hardcore players only', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 2,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $playerGame->achievements_unlocked = 3;
    $playerGame->achievements_unlocked_hardcore = 1;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeTrue();
    expect($game->players_total)->toEqual(3);
    expect($game->players_hardcore)->toEqual(2);
});

it('given unlock counts remain above zero, persists the new counts without changing game player counts', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 2,
        'achievements_unlocked_hardcore' => 1,
    ]);
    $playerGame->achievements_unlocked = 5;
    $playerGame->achievements_unlocked_hardcore = 4;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    $playerGame->refresh();
    expect($hasPlayerCountChanged)->toBeFalse();
    expect($game->players_total)->toEqual(3);
    expect($game->players_hardcore)->toEqual(1);
    expect($playerGame->achievements_unlocked)->toEqual(5);
    expect($playerGame->achievements_unlocked_hardcore)->toEqual(4);
});

it('given a ranked player loses their last unlock, decrements total and hardcore players', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 1,
        'achievements_unlocked_hardcore' => 1,
    ]);
    $playerGame->achievements_unlocked = 0;
    $playerGame->achievements_unlocked_hardcore = 0;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeTrue();
    expect($game->players_total)->toEqual(2);
    expect($game->players_hardcore)->toEqual(0);
});

it('given a player loses their last hardcore unlock while keeping softcore unlocks, decrements hardcore players only', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 2])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 2,
        'achievements_unlocked_hardcore' => 1,
    ]);
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 0;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeTrue();
    expect($game->players_total)->toEqual(3);
    expect($game->players_hardcore)->toEqual(1);
});

it('given an unranked player earns their first unlock, persists the unlock count without changing game player counts', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    UnrankedUser::create(['user_id' => $user->id]);
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 1;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    $playerGame->refresh();
    expect($hasPlayerCountChanged)->toBeFalse();
    expect($game->players_total)->toEqual(3);
    expect($game->players_hardcore)->toEqual(1);
    expect($playerGame->achievements_unlocked)->toEqual(1);
});

it('given null game player counts, initializes them from zero before applying the delta', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => null, 'players_hardcore' => null])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 0;

    // Act
    (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($game->players_total)->toBe(1);
    expect($game->players_hardcore)->toBe(0);
});

it('given zero game player counts, clamps counts at zero when decrementing', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 0, 'players_hardcore' => 0])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 1,
        'achievements_unlocked_hardcore' => 1,
    ]);
    $playerGame->achievements_unlocked = 0;
    $playerGame->achievements_unlocked_hardcore = 0;

    // Act
    (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($game->players_total)->toBe(0);
    expect($game->players_hardcore)->toBe(0);
});

it('given a stale player game model from a concurrent run, counts the player only once', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $initialPlayerGame = PlayerGame::where('user_id', $user->id)->first();
    $stalePlayerGame = PlayerGame::where('user_id', $user->id)->first();
    $initialPlayerGame->achievements_unlocked = 1;
    $initialPlayerGame->achievements_unlocked_hardcore = 1;
    $stalePlayerGame->achievements_unlocked = 1;
    $stalePlayerGame->achievements_unlocked_hardcore = 1;

    // Act
    $hasInitialRunChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($initialPlayerGame);
    $hasStaleRunChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($stalePlayerGame);

    // Assert
    $game->refresh();
    expect($hasInitialRunChanged)->toBeTrue();
    expect($hasStaleRunChanged)->toBeFalse();
    expect($game->players_total)->toEqual(4);
    expect($game->players_hardcore)->toEqual(2);
});

it('given a stale player game model with unchanged unlock counts after a newer unlock was persisted, preserves the newer counts', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 4, 'players_hardcore' => 2])->save();
    $user = User::factory()->create();
    $stalePlayerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    DB::table('player_games')->where('id', $stalePlayerGame->id)->update([
        'achievements_unlocked' => 1,
        'achievements_unlocked_hardcore' => 1,
    ]);
    $stalePlayerGame->achievements_unlocked = 0;
    $stalePlayerGame->achievements_unlocked_hardcore = 0;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($stalePlayerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeFalse();
    expect($game->players_total)->toEqual(4);
    expect($game->players_hardcore)->toEqual(2);
    expect(DB::table('player_games')->where('id', $stalePlayerGame->id)->value('achievements_unlocked'))->toEqual(1);
    expect(DB::table('player_games')->where('id', $stalePlayerGame->id)->value('achievements_unlocked_hardcore'))->toEqual(1);
});

it('given a stale player game model with only total unlocks changed after a newer hardcore unlock was persisted, preserves the hardcore count', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 4, 'players_hardcore' => 2])->save();
    $user = User::factory()->create();
    $stalePlayerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 1,
        'achievements_unlocked_hardcore' => 0,
    ]);
    DB::table('player_games')->where('id', $stalePlayerGame->id)->update([
        'achievements_unlocked' => 2,
        'achievements_unlocked_hardcore' => 1,
    ]);
    $stalePlayerGame->achievements_unlocked = 2;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($stalePlayerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeFalse();
    expect($game->players_total)->toEqual(4);
    expect($game->players_hardcore)->toEqual(2);
    expect(DB::table('player_games')->where('id', $stalePlayerGame->id)->value('achievements_unlocked_hardcore'))->toEqual(1);
});

it('given the player game record no longer exists, leaves game player counts unchanged', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 3, 'players_hardcore' => 1])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    DB::table('player_games')->where('id', $playerGame->id)->delete();
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 1;

    // Act
    $hasPlayerCountChanged = (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($hasPlayerCountChanged)->toBeFalse();
    expect($game->players_total)->toEqual(3);
    expect($game->players_hardcore)->toEqual(1);
    expect(DB::table('player_games')->where('id', $playerGame->id)->exists())->toBeFalse();
});

it('given an unlock count crosses zero, mirrors the updated player counts to the base achievement set', function () {
    // Arrange
    $game = $this->seedGame(withHash: false);
    $game->forceFill(['players_total' => 5, 'players_hardcore' => 2])->save();
    $coreSet = $game->achievementSets()->first();
    $coreSet->forceFill(['players_total' => 0, 'players_hardcore' => 0])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $playerGame->achievements_unlocked = 1;
    $playerGame->achievements_unlocked_hardcore = 1;

    // Act
    (new UpdatePlayerGameUnlockCountsAction())->execute($playerGame);

    // Assert
    $coreSet->refresh();
    expect($coreSet->players_total)->toEqual(6);
    expect($coreSet->players_hardcore)->toEqual(3);
});
