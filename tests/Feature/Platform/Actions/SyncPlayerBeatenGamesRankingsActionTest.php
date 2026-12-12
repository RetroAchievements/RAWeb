<?php

declare(strict_types=1);

use App\Models\Game;
use App\Models\PlayerStat;
use App\Models\PlayerStatRanking;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\SyncPlayerBeatenGamesRankingsAction;
use App\Platform\Enums\PlayerStatRankingKind;
use App\Platform\Enums\PlayerStatType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('given retail and hack beaten awards, writes overall and system ranking rows with the latest game', function () {
    // Arrange
    $user = User::factory()->create();
    $system = System::factory()->create();
    $retailGame = Game::factory()->create(['system_id' => $system->id]);
    $hackGame = Game::factory()->create(['system_id' => $system->id]);

    foreach ([null, $system->id] as $systemId) {
        PlayerStat::factory()->create([
            'user_id' => $user->id, 'system_id' => $systemId, 'last_game_id' => $retailGame->id,
            'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 3, 'stat_updated_at' => Carbon::parse('2026-01-05 10:00:00'),
        ]);
        PlayerStat::factory()->create([
            'user_id' => $user->id, 'system_id' => $systemId, 'last_game_id' => $hackGame->id,
            'type' => PlayerStatType::GamesBeatenHardcoreHacks, 'value' => 2, 'stat_updated_at' => Carbon::parse('2026-01-07 10:00:00'),
        ]);
    }

    // Act
    $hasUpdatedRankings = (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Assert
    expect($hasUpdatedRankings)->toBeTrue();
    expect(PlayerStatRanking::where('user_id', $user->id)->count())->toEqual(6); // retail, hacks, and all-beaten rows across both overall and system leaderboards

    $overallAllBeaten = PlayerStatRanking::whereNull('system_id')->where('kind', PlayerStatRankingKind::AllBeaten)->first();
    expect($overallAllBeaten->total)->toEqual(5);
    expect($overallAllBeaten->last_game_id)->toEqual($hackGame->id);
    expect($overallAllBeaten->last_affected_at->toDateTimeString())->toEqual('2026-01-07 10:00:00');

    $systemRetailBeaten = PlayerStatRanking::where('system_id', $system->id)->where('kind', PlayerStatRankingKind::RetailBeaten)->first();
    expect($systemRetailBeaten->total)->toEqual(3);
    expect($systemRetailBeaten->last_game_id)->toEqual($retailGame->id);
});

it('given stored rankings already match player stats, returns false', function () {
    // Arrange
    $user = User::factory()->create();
    $game = Game::factory()->create();
    PlayerStat::factory()->create([
        'user_id' => $user->id, 'last_game_id' => $game->id,
        'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 3,
    ]);
    (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Act
    $hasUpdatedRankings = (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Assert
    expect($hasUpdatedRankings)->toBeFalse();
});

it('given a player has no remaining beaten stats, deletes their stale ranking rows', function () {
    // Arrange
    $user = User::factory()->create();
    PlayerStatRanking::factory()->create(['user_id' => $user->id, 'total' => 4]);

    // Act
    $hasUpdatedRankings = (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Assert
    expect($hasUpdatedRankings)->toBeTrue();
    expect(PlayerStatRanking::where('user_id', $user->id)->exists())->toBeFalse();
});

it('given beaten awards on a homebrew system, omits the retail row and excludes retail from the all-beaten total', function () {
    // Arrange
    $user = User::factory()->create();
    $homebrewSystem = System::factory()->create(['id' => 71]);
    $game = Game::factory()->create(['system_id' => $homebrewSystem->id]);

    PlayerStat::factory()->create([
        'user_id' => $user->id, 'system_id' => $homebrewSystem->id, 'last_game_id' => $game->id,
        'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 2,
    ]);
    PlayerStat::factory()->create([
        'user_id' => $user->id, 'system_id' => $homebrewSystem->id, 'last_game_id' => $game->id,
        'type' => PlayerStatType::GamesBeatenHardcoreHomebrew, 'value' => 3,
    ]);

    // Act
    (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Assert
    $rows = PlayerStatRanking::where('system_id', $homebrewSystem->id)->get()->keyBy(fn ($row) => $row->kind->value);
    expect($rows->has(PlayerStatRankingKind::RetailBeaten->value))->toBeFalse();
    expect($rows->get(PlayerStatRankingKind::AllBeaten->value)->total)->toEqual(3);
});
