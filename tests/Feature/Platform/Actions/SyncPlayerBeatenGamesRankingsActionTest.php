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

it('given a player beats a game on a new system, updates changed rows in place and leaves unchanged rows untouched', function () {
    // Arrange
    $user = User::factory()->create();
    $firstSystem = System::factory()->create();
    $secondSystem = System::factory()->create();
    $firstGame = Game::factory()->create(['system_id' => $firstSystem->id]);
    $secondGame = Game::factory()->create(['system_id' => $secondSystem->id]);

    $overallRetailStat = PlayerStat::factory()->create([
        'user_id' => $user->id, 'system_id' => null, 'last_game_id' => $firstGame->id,
        'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 3, 'stat_updated_at' => Carbon::parse('2026-01-05 10:00:00'),
    ]);
    PlayerStat::factory()->create([
        'user_id' => $user->id, 'system_id' => $firstSystem->id, 'last_game_id' => $firstGame->id,
        'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 3, 'stat_updated_at' => Carbon::parse('2026-01-05 10:00:00'),
    ]);
    (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);
    $originalRowIdsByKey = PlayerStatRanking::where('user_id', $user->id)->get()
        ->mapWithKeys(fn ($row) => [($row->system_id ?? 'overall') . ':' . $row->kind->value => $row->id]);

    $overallRetailStat->update([
        'value' => 4, 'last_game_id' => $secondGame->id, 'stat_updated_at' => Carbon::parse('2026-01-09 10:00:00'),
    ]);
    PlayerStat::factory()->create([
        'user_id' => $user->id, 'system_id' => $secondSystem->id, 'last_game_id' => $secondGame->id,
        'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 1, 'stat_updated_at' => Carbon::parse('2026-01-09 10:00:00'),
    ]);

    // Act
    $hasUpdatedRankings = (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Assert
    expect($hasUpdatedRankings)->toBeTrue();
    expect(PlayerStatRanking::where('user_id', $user->id)->count())->toEqual(6);

    $rows = PlayerStatRanking::where('user_id', $user->id)->get()
        ->keyBy(fn ($row) => ($row->system_id ?? 'overall') . ':' . $row->kind->value);

    foreach ($originalRowIdsByKey as $key => $originalRowId) {
        expect($rows->get($key)->id)->toEqual($originalRowId);
    }

    $overallRetailBeaten = $rows->get('overall:' . PlayerStatRankingKind::RetailBeaten->value);
    expect($overallRetailBeaten->total)->toEqual(4);
    expect($overallRetailBeaten->last_game_id)->toEqual($secondGame->id);
    expect($overallRetailBeaten->last_affected_at->toDateTimeString())->toEqual('2026-01-09 10:00:00');

    $firstSystemRetailBeaten = $rows->get($firstSystem->id . ':' . PlayerStatRankingKind::RetailBeaten->value);
    expect($firstSystemRetailBeaten->total)->toEqual(3);
    expect($firstSystemRetailBeaten->last_game_id)->toEqual($firstGame->id);

    expect($rows->get($secondSystem->id . ':' . PlayerStatRankingKind::RetailBeaten->value)->total)->toEqual(1);
    expect($rows->get($secondSystem->id . ':' . PlayerStatRankingKind::AllBeaten->value)->total)->toEqual(1);
});

it('given duplicate stored rows for one leaderboard, keeps the oldest row and deletes any copies', function () {
    // Arrange
    $user = User::factory()->create();
    $game = Game::factory()->create();
    PlayerStat::factory()->create([
        'user_id' => $user->id, 'system_id' => null, 'last_game_id' => $game->id,
        'type' => PlayerStatType::GamesBeatenHardcoreRetail, 'value' => 3, 'stat_updated_at' => Carbon::parse('2026-01-05 10:00:00'),
    ]);

    $matchingRowValues = [
        'user_id' => $user->id, 'system_id' => null, 'total' => 3,
        'last_game_id' => $game->id, 'last_affected_at' => Carbon::parse('2026-01-05 10:00:00'),
    ];
    $originalRetailRow = PlayerStatRanking::factory()->create([...$matchingRowValues, 'kind' => PlayerStatRankingKind::RetailBeaten]);
    $allBeatenRow = PlayerStatRanking::factory()->create([...$matchingRowValues, 'kind' => PlayerStatRankingKind::AllBeaten]);
    PlayerStatRanking::factory()->count(2)->create([...$matchingRowValues, 'kind' => PlayerStatRankingKind::RetailBeaten]);

    // Act
    $hasUpdatedRankings = (new SyncPlayerBeatenGamesRankingsAction())->execute($user->id);

    // Assert
    expect($hasUpdatedRankings)->toBeTrue();
    expect(PlayerStatRanking::where('user_id', $user->id)->pluck('id')->sort()->values()->all())
        ->toEqual([$originalRetailRow->id, $allBeatenRow->id]);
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
