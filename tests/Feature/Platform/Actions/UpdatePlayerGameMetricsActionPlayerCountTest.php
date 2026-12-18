<?php

declare(strict_types=1);

use App\Models\PlayerAchievement;
use App\Models\PlayerGame;
use App\Models\User;
use App\Platform\Actions\UpdatePlayerGameMetricsAction;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Jobs\UpdateGameAchievementsMetricsJob;
use App\Platform\Jobs\UpdateGamePlayerCountJob;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

it('given a player unlocks their first achievement, increments game player counts inline without dispatching UpdateGamePlayerCountJob', function () {
    // Arrange
    Queue::fake();
    $game = $this->seedGame(achievements: 2, withHash: false);
    $game->forceFill(['players_total' => 4, 'players_hardcore' => 2])->save();
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $game->achievements()->first()->id,
        'unlocked_at' => now(),
        'unlocked_hardcore_at' => now(),
    ]);

    // Act
    (new UpdatePlayerGameMetricsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    expect($game->players_total)->toEqual(5);
    expect($game->players_hardcore)->toEqual(3);
    Queue::assertNotPushed(UpdateGamePlayerCountJob::class);
});

it('given a player unlocks their first achievement, dispatches a delayed UpdateGameAchievementsMetricsJob on the game-player-count queue', function () {
    // Arrange
    Queue::fake();
    $this->freezeTime();
    $game = $this->seedGame(achievements: 2, withHash: false);
    $user = User::factory()->create();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $game->achievements()->first()->id,
        'unlocked_at' => now(),
    ]);

    // Act
    (new UpdatePlayerGameMetricsAction())->execute($playerGame);

    // Assert
    Queue::assertPushedOn(
        'game-player-count',
        UpdateGameAchievementsMetricsJob::class,
        fn (UpdateGameAchievementsMetricsJob $job) => $job->delay instanceof CarbonInterface && $job->delay->equalTo(now()->addSeconds(60)),
    );
});

it('given a subsequent unlock that does not change player counts, does not dispatch UpdateGameAchievementsMetricsJob', function () {
    // Arrange
    Queue::fake();
    $game = $this->seedGame(achievements: 2, withHash: false);
    $game->forceFill(['players_total' => 4, 'players_hardcore' => 2])->save();
    $user = User::factory()->create();
    $achievements = $game->achievements()->get();
    $playerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'achievements_unlocked' => 1,
        'achievements_unlocked_hardcore' => 1,
    ]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $achievements->get(0)->id,
        'unlocked_at' => now(),
        'unlocked_hardcore_at' => now(),
    ]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $achievements->get(1)->id,
        'unlocked_at' => now(),
        'unlocked_hardcore_at' => now(),
    ]);

    // Act
    (new UpdatePlayerGameMetricsAction())->execute($playerGame);

    // Assert
    $game->refresh();
    $playerGame->refresh();
    expect($playerGame->achievements_unlocked)->toEqual(2);
    expect($game->players_total)->toEqual(4);
    expect($game->players_hardcore)->toEqual(2);
    Queue::assertNotPushed(UpdateGameAchievementsMetricsJob::class);
});

it('given a subset unlock is processed on the parent game first, increments player counts when the subset game is processed', function () {
    // Arrange
    Queue::fake();
    $parentGame = $this->seedGame(achievements: 1, withHash: false);
    $parentGame->forceFill(['players_total' => 0, 'players_hardcore' => 0])->save();
    $subsetGame = $this->seedSubset($parentGame, AchievementSetType::Bonus, achievements: 1);
    $subsetGame->forceFill(['players_total' => 0, 'players_hardcore' => 0])->save();
    $user = User::factory()->create();
    $parentPlayerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $parentGame->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    $subsetPlayerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $subsetGame->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $subsetGame->achievements()->first()->id,
        'unlocked_at' => now(),
        'unlocked_hardcore_at' => now(),
    ]);

    // Act
    (new UpdatePlayerGameMetricsAction())->execute($parentPlayerGame);
    (new UpdatePlayerGameMetricsAction())->execute($subsetPlayerGame);

    // Assert
    $subsetGame->refresh();
    expect($subsetGame->players_total)->toEqual(1);
    expect($subsetGame->players_hardcore)->toEqual(1);
});

it('given a player unlocks a subset achievement, leaves the parent game player counts unchanged', function () {
    // Arrange
    Queue::fake();
    $parentGame = $this->seedGame(achievements: 1, withHash: false);
    $parentGame->forceFill(['players_total' => 0, 'players_hardcore' => 0])->save();
    $subsetGame = $this->seedSubset($parentGame, AchievementSetType::Bonus, achievements: 1);
    $user = User::factory()->create();
    $parentPlayerGame = PlayerGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => $parentGame->id,
        'achievements_unlocked' => 0,
        'achievements_unlocked_hardcore' => 0,
    ]);
    PlayerAchievement::factory()->create([
        'user_id' => $user->id,
        'achievement_id' => $subsetGame->achievements()->first()->id,
        'unlocked_at' => now(),
        'unlocked_hardcore_at' => now(),
    ]);

    // Act
    (new UpdatePlayerGameMetricsAction())->execute($parentPlayerGame);

    // Assert
    $parentGame->refresh();
    expect($parentGame->players_total)->toEqual(0);
    expect($parentGame->players_hardcore)->toEqual(0);
    Queue::assertNotPushed(UpdateGameAchievementsMetricsJob::class);
});
