<?php

declare(strict_types=1);

use App\Models\Game;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\UpdatePlayerBeatenGamesStatsAction;
use App\Platform\Commands\UpdateBeatenGamesLeaderboard;
use App\Platform\Jobs\UpdateBeatenGamesLeaderboardJob;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Tests\Feature\Platform\Concerns\TestsPlayerBadges;

uses(LazilyRefreshDatabase::class);
uses(TestsPlayerBadges::class);

function fakeQueueForBeatenLeaderboardJobs(): QueueFake
{
    config(['queue.default' => 'redis']);

    return Queue::fake();
}

/**
 * @return string[]
 */
function getRebuiltBeatenLeaderboardSystems(QueueFake $queue): array
{
    return $queue->pushed(UpdateBeatenGamesLeaderboardJob::class)
        ->map(fn (UpdateBeatenGamesLeaderboardJob $job) => $job->tags()[1])
        ->unique()
        ->sort()
        ->values()
        ->all();
}

it('given a beat on one system, rebuilds only that system and the overall leaderboard', function () {
    // Arrange
    $queue = fakeQueueForBeatenLeaderboardJobs();
    $user = User::factory()->create();
    $changedSystem = System::factory()->create();
    System::factory()->create();

    $this->addGameBeatenAward($user, Game::factory()->create(['system_id' => $changedSystem->id]));
    (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

    // Act
    $this->artisan(UpdateBeatenGamesLeaderboard::class, ['--only-changed' => true])->assertSuccessful();

    // Assert
    expect(getRebuiltBeatenLeaderboardSystems($queue))->toEqual(["system:{$changedSystem->id}", 'system:overall']);
    Queue::assertPushed(UpdateBeatenGamesLeaderboardJob::class, 8);
});

it('given no changes since the last run, no jobs get dispatched', function () {
    // Arrange
    $user = User::factory()->create();
    $system = System::factory()->create();

    $this->addGameBeatenAward($user, Game::factory()->create(['system_id' => $system->id]));
    (new UpdatePlayerBeatenGamesStatsAction())->execute($user);
    $this->artisan(UpdateBeatenGamesLeaderboard::class, ['--only-changed' => true])->assertSuccessful();

    fakeQueueForBeatenLeaderboardJobs();

    // Act
    $this->artisan(UpdateBeatenGamesLeaderboard::class, ['--only-changed' => true])->assertSuccessful();

    // Assert
    Queue::assertNothingPushed();
});

it('given a newly unranked user, rebuilds all the leaderboards they were previously ranked on', function () {
    // Arrange
    $user = User::factory()->create();
    $system = System::factory()->create();

    $this->addGameBeatenAward($user, Game::factory()->create(['system_id' => $system->id]));
    (new UpdatePlayerBeatenGamesStatsAction())->execute($user);
    $this->artisan(UpdateBeatenGamesLeaderboard::class, ['--only-changed' => true])->assertSuccessful();

    $user->update(['unranked_at' => now()]);
    (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

    $queue = fakeQueueForBeatenLeaderboardJobs();

    // Act
    $this->artisan(UpdateBeatenGamesLeaderboard::class, ['--only-changed' => true])->assertSuccessful();

    // Assert
    expect(getRebuiltBeatenLeaderboardSystems($queue))->toEqual(["system:{$system->id}", 'system:overall']);
});

it('always rebuilds the leaderboards unranked users have stats on', function () {
    // Arrange
    $user = User::factory()->create();
    $system = System::factory()->create();

    $this->addGameBeatenAward($user, Game::factory()->create(['system_id' => $system->id]));
    (new UpdatePlayerBeatenGamesStatsAction())->execute($user);
    Cache::flush();

    $user->update(['unranked_at' => now()]);
    (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

    $queue = fakeQueueForBeatenLeaderboardJobs();

    // Act
    $this->artisan(UpdateBeatenGamesLeaderboard::class, ['--only-changed' => true])->assertSuccessful();

    // Assert
    expect(getRebuiltBeatenLeaderboardSystems($queue))->toEqual(["system:{$system->id}", 'system:overall']);
});
