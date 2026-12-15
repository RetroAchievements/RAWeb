<?php

declare(strict_types=1);

use App\Actions\ClearAccountDataAction;
use App\Enums\Permissions;
use App\Models\Achievement;
use App\Models\Game;
use App\Models\GameHash;
use App\Models\PlayerAchievementSet;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\RecordPlayerSessionHeartbeatAction;
use App\Platform\Actions\ResumePlayerSessionAction;
use App\Platform\Actions\UnlockPlayerAchievementAction;
use App\Platform\Actions\UpsertGameCoreAchievementSetFromLegacyFlagsAction;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Events\PlayerSessionHeartbeat;
use App\Platform\Events\PlayerSessionResumed;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferService;
use App\Platform\Services\UserLastActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class)->group('redis');

beforeEach(function () {
    config([
        'cache.default' => 'redis',
        'feature.player_session_buffer' => true,
        'database.redis.default.database' => 15,
        'database.redis.cache.database' => 15,
        'database.redis.options.prefix' => 'raweb_test_prefix_',
        ...(getenv('LARAVEL_SAIL') && !getenv('REDIS_HOST')
            ? ['database.redis.default.host' => 'redis', 'database.redis.cache.host' => 'redis']
            : []),
    ]);
    Redis::purge();

    try {
        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        Redis::ping();
    } catch (Throwable $exception) {
        if (getenv('CI')) {
            $this->fail('Redis server is unreachable in CI: ' . $exception->getMessage());
        }

        $this->markTestSkipped('Redis server is not reachable: ' . $exception->getMessage());
    }

    /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
    Redis::flushdb();
    Carbon::setTestNow(Carbon::parse('2026-12-03 15:00:00'));
});

function createPublishedGameWithUser(int $initialPlaytimeSeconds = 600, int $pointsHardcore = 100, int $points = 0): array
{
    $now = Carbon::now();
    $system = System::factory()->create();
    $game = Game::factory()->create(['system_id' => $system->id]);
    Achievement::factory()->promoted()->count(3)->create(['game_id' => $game->id]);
    (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($game);

    $coreSet = $game->achievementSets()->where('type', AchievementSetType::Core)->firstOrFail();
    $coreSet->achievements_first_published_at = $now->clone()->subDays(5);
    $coreSet->save();

    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $user = User::factory()->create([
        'points' => $points,
        'points_hardcore' => $pointsHardcore,
    ]);

    if ($initialPlaytimeSeconds > 0) {
        PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => $initialPlaytimeSeconds,
            'last_played_at' => $now->clone()->subMinutes(10),
        ]);
    }

    return [$user, $game, $gameHash, $coreSet];
}

function seedBufferedSession(
    User $user,
    Game $game,
    GameHash $gameHash,
    string $presence = 'Start',
    string $userAgent = 'RetroArch/1.19.1',
): PlayerSession {
    return (new ResumePlayerSessionAction())->execute(
        $user,
        $game,
        $gameHash,
        $presence,
        Carbon::now(),
        $userAgent,
        '127.0.0.1',
    );
}

function sendHeartbeat(
    User $user,
    Game $game,
    GameHash $gameHash,
    string $presence,
    string $userAgent = 'RetroArch/1.19.1',
): void {
    request()->headers->set('User-Agent', $userAgent);
    app(RecordPlayerSessionHeartbeatAction::class)->execute($user, $game, $presence, $gameHash);
}

describe('Redis heartbeat buffering integration', function () {
    it('given an active seeded session, updates Redis without queuing a job and flushes via Artisan', function () {
        // ARRANGE
        [$user, $game, $gameHash] = createPublishedGameWithUser();
        $session = seedBufferedSession($user, $game, $gameHash, 'Title Screen');

        Queue::fake();
        Event::fake([PlayerSessionHeartbeat::class]);

        $pingAt = Carbon::now()->addMinutes(3);
        Carbon::setTestNow($pingAt);

        // ACT
        sendHeartbeat($user, $game, $gameHash, 'Level 1-1');

        // ASSERT
        Event::assertNotDispatched(PlayerSessionHeartbeat::class);
        Queue::assertNothingPushed();

        $sessionKey = app(PlayerSessionBufferService::class)->buildSessionKey($user->id, $game->id);
        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        expect((int) Redis::ttl($sessionKey))->toBeGreaterThan(0);

        $cachedActivity = app(UserLastActivityService::class)->getCachedLastActivity($user->id);
        expect($cachedActivity?->timestamp)->toEqual($pingAt->timestamp);

        // MariaDB still holds the pre-flush values until the scheduled flush runs.
        expect($session->fresh()->duration)->toEqual(1);
        expect($session->fresh()->rich_presence)->toEqual('Title Screen');

        $this->artisan('ra:platform:flush-session-heartbeats')
            ->expectsOutput('Flushed 1 player session heartbeat records to database.')
            ->assertSuccessful();

        $session->refresh();
        expect($session->duration)->toEqual(3);
        expect($session->rich_presence)->toEqual('Level 1-1');
        expect($session->rich_presence_updated_at->timestamp)->toEqual($pingAt->timestamp);

        expect(PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->value('playtime_total'))->toEqual(720);

        $user->refresh();
        expect($user->rich_presence)->toEqual('Level 1-1');
        expect($user->rich_presence_game_id)->toEqual($game->id);
    });

    it('given pings at 600 and 601 seconds after the last heartbeat, buffers at 600 seconds and starts a new session at 601 seconds', function () {
        // ARRANGE
        $startAt = Carbon::now();
        [$onTimeUser, $game, $gameHash] = createPublishedGameWithUser();
        $lateUser = User::factory()->create();
        PlayerGame::factory()->create([
            'user_id' => $lateUser->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
        ]);

        seedBufferedSession($onTimeUser, $game, $gameHash);
        $firstLateSession = seedBufferedSession($lateUser, $game, $gameHash);

        // ACT
        Carbon::setTestNow($startAt->clone()->addSeconds(600));
        sendHeartbeat($onTimeUser, $game, $gameHash, 'On Time');

        Carbon::setTestNow($startAt->clone()->addSeconds(601));
        sendHeartbeat($lateUser, $game, $gameHash, 'Late');

        // ASSERT
        $onTimeSessions = PlayerSession::where('user_id', $onTimeUser->id)->where('game_id', $game->id)->get();
        expect($onTimeSessions)->toHaveCount(1);
        expect($onTimeSessions->first()->duration)->toEqual(1); // still buffered in Redis

        $lateSessions = PlayerSession::where('user_id', $lateUser->id)->where('game_id', $game->id)->orderBy('id')->get();
        expect($lateSessions)->toHaveCount(2);
        expect($lateSessions[0]->id)->toEqual($firstLateSession->id);
        expect($lateSessions[1]->rich_presence)->toEqual('Late');
        expect($lateSessions[1]->duration)->toEqual(1);
    });

    it('given a different user agent or game hash, misses Redis while still hitting across multi-disc swaps', function () {
        // ARRANGE
        [$user, $game, $gameHash] = createPublishedGameWithUser();
        $otherGameHash = GameHash::factory()->create(['game_id' => $game->id, 'name' => 'Game Title (JP)']);
        seedBufferedSession($user, $game, $gameHash, 'Title Screen');

        Event::fake([PlayerSessionHeartbeat::class, PlayerSessionResumed::class]);
        Carbon::setTestNow(Carbon::now()->addMinutes(2));

        // ACT
        // ... mismatched UA and mismatched hash both miss ...
        sendHeartbeat($user, $game, $gameHash, 'Different UA', 'BizHawk/2.9');
        sendHeartbeat($user, $game, $otherGameHash, 'Different Hash');

        // ASSERT
        Event::assertDispatched(PlayerSessionHeartbeat::class, 2);
        Event::assertNotDispatched(PlayerSessionResumed::class);

        // ... multi-disc hashes share effective hash ID 0 and hit across disc swaps ...
        $disc1 = GameHash::factory()->create(['game_id' => $game->id, 'system_id' => $game->system_id, 'name' => 'RPG (Disc 1)']);
        $disc2 = GameHash::factory()->create(['game_id' => $game->id, 'system_id' => $game->system_id, 'name' => 'RPG (Disc 2)']);

        seedBufferedSession($user, $game, $disc1, 'Disc 1 Scene', 'DuckStation/0.1');
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        sendHeartbeat($user, $game, $disc2, 'Disc 2 Scene', 'DuckStation/0.1');

        Event::assertDispatched(PlayerSessionResumed::class, 1);
    });

    it('given an unlock occurs while Redis holds newer buffered data, produces the same totals', function () {
        // ARRANGE
        [$user, $game, $gameHash, $coreSet] = createPublishedGameWithUser(initialPlaytimeSeconds: 0, pointsHardcore: 0, points: 0);

        // ... start session, generate initial metrics (playtime_total > 0), then seed Redis ...
        $session = seedBufferedSession($user, $game, $gameHash, 'Start');
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        seedBufferedSession($user, $game, $gameHash, 'Level 1');
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        seedBufferedSession($user, $game, $gameHash, 'Level 2');

        // ... buffer a newer heartbeat without flushing, then unlock 45 seconds later ...
        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        sendHeartbeat($user, $game, $gameHash, 'Boss Room');

        $unlockAt = Carbon::now()->addSeconds(45);
        Carbon::setTestNow($unlockAt);
        $achievement = $game->achievements->firstOrFail();

        // ACT
        (new UnlockPlayerAchievementAction())->execute($user, $achievement, true, $unlockAt, null, $gameHash, 'RetroArch/1.19.1');

        // ASSERT
        $session->refresh();
        expect($session->rich_presence)->toEqual('Boss Room');
        expect($session->duration)->toEqual(6);
        expect($session->hardcore)->toBeTruthy();

        // ... elapsed from 15:00:00 to 15:06:45 = 405 seconds ...
        expect(PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->value('playtime_total'))->toEqual(405);

        $playerAchievementSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreSet->id)
            ->firstOrFail();
        expect($playerAchievementSet->time_taken)->toEqual(405);
        expect($playerAchievementSet->time_taken_hardcore)->toEqual(405);
    });

    it('given Redis keys are deleted, recovers and extends the existing session from MariaDB', function () {
        // ARRANGE
        [$user, $game, $gameHash] = createPublishedGameWithUser();
        $session = seedBufferedSession($user, $game, $gameHash, 'Stage 1');

        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        Redis::flushdb();
        Carbon::setTestNow(Carbon::now()->addMinutes(3));

        // ACT
        sendHeartbeat($user, $game, $gameHash, 'Stage 2');

        // ASSERT
        $sessions = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->get();
        expect($sessions)->toHaveCount(1);
        expect($sessions->first()->id)->toEqual($session->id);
        expect($sessions->first()->duration)->toEqual(3);
        expect($sessions->first()->rich_presence)->toEqual('Stage 2');
    });

    it('given an account is cleared or banned, does not write presence back on flush', function () {
        // ARRANGE
        [$clearedUser, $game, $gameHash] = createPublishedGameWithUser();
        $bannedUser = User::factory()->create();
        PlayerGame::factory()->create([
            'user_id' => $bannedUser->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
        ]);

        seedBufferedSession($clearedUser, $game, $gameHash, 'Before Clear');
        seedBufferedSession($bannedUser, $game, $gameHash, 'Before Ban');

        Carbon::setTestNow(Carbon::now()->addMinutes(2));
        sendHeartbeat($clearedUser, $game, $gameHash, 'Buffered Before Clear');
        sendHeartbeat($bannedUser, $game, $gameHash, 'Buffered Before Ban');

        // ACT
        (new ClearAccountDataAction())->execute($clearedUser);
        banAccountByUsername($bannedUser->username, Permissions::Banned);
        app(PlayerSessionBufferService::class)->flushToDatabase();

        // ASSERT
        expect($clearedUser->fresh()->rich_presence)->toBeNull();
        expect($clearedUser->fresh()->rich_presence_updated_at)->toBeNull();
        expect($bannedUser->fresh()->rich_presence)->toBeNull();
        expect($bannedUser->fresh()->rich_presence_updated_at)->toBeNull();
    });

    it('given player_games playtime_total is zero, does not seed Redis', function () {
        // ARRANGE
        [$user, $game, $gameHash] = createPublishedGameWithUser(initialPlaytimeSeconds: 0);

        // ACT
        seedBufferedSession($user, $game, $gameHash, 'First Play');

        // ASSERT
        $sessionKey = app(PlayerSessionBufferService::class)->buildSessionKey($user->id, $game->id);
        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        expect((int) Redis::exists($sessionKey))->toEqual(0);
    });

    it('given active ping HTTP requests, buffers the follow-up ping in Redis', function () {
        // ARRANGE
        [$user, $game, $gameHash] = createPublishedGameWithUser();
        $user->connect_token = 'testconnecttoken';
        $user->setAttribute('Permissions', Permissions::Registered);
        $user->save();

        $ping = fn (string $presence) => $this->withHeader('User-Agent', 'RetroArch/1.19.1')
            ->post('dorequest.php', [
                'u' => $user->username,
                't' => $user->connect_token,
                'r' => 'ping',
                'g' => $game->id,
                'm' => $presence,
                'x' => $gameHash->md5,
            ])
            ->assertSuccessful()
            ->assertExactJson(['Success' => true]);

        // ... first ping creates and seeds the session via the fallback path ...
        $ping('Title Screen');
        $session = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->firstOrFail();

        Carbon::setTestNow(Carbon::now()->addMinutes(3));
        Event::fake([PlayerSessionHeartbeat::class]);

        // ACT
        $ping('Dungeon 1');

        // ASSERT
        Event::assertNotDispatched(PlayerSessionHeartbeat::class);
        expect($session->fresh()->duration)->toEqual(1);

        expect(app(PlayerSessionBufferService::class)->flushToDatabase())->toEqual(1);
        expect($session->fresh()->duration)->toEqual(3);
        expect($session->fresh()->rich_presence)->toEqual('Dungeon 1');
    });

    it('given a hardcore unlock flips the session to hardcore, adds hardcore time on subsequent buffered pings', function () {
        // ARRANGE
        [$user, $game, $gameHash, $coreSet] = createPublishedGameWithUser(initialPlaytimeSeconds: 600, pointsHardcore: 0, points: 0);
        seedBufferedSession($user, $game, $gameHash);

        $unlockAt = Carbon::now()->addMinutes(2);
        Carbon::setTestNow($unlockAt);
        (new UnlockPlayerAchievementAction())->execute($user, $game->achievements->firstOrFail(), true, $unlockAt, null, $gameHash, 'RetroArch/1.19.1');

        $beforeHardcoreTime = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreSet->id)
            ->value('time_taken_hardcore');

        // ACT
        Carbon::setTestNow($unlockAt->clone()->addMinutes(3));
        Event::fake([PlayerSessionHeartbeat::class]);
        sendHeartbeat($user, $game, $gameHash, 'After Unlock');
        app(PlayerSessionBufferService::class)->flushToDatabase();

        // ASSERT
        Event::assertNotDispatched(PlayerSessionHeartbeat::class);

        $afterHardcoreTime = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreSet->id)
            ->value('time_taken_hardcore');
        expect($afterHardcoreTime)->toEqual($beforeHardcoreTime + 180);
    });

    it('given the user gains hardcore points after the session was seeded, adds hardcore time on flush', function () {
        // ARRANGE
        [$user, $game, $gameHash, $coreSet] = createPublishedGameWithUser(initialPlaytimeSeconds: 600, pointsHardcore: 100, points: 500);
        $playerAchievementSet = PlayerAchievementSet::create([
            'user_id' => $user->id,
            'achievement_set_id' => $coreSet->id,
            'time_taken' => 600,
            'time_taken_hardcore' => 600,
        ]);
        seedBufferedSession($user, $game, $gameHash);

        $user->update(['points_hardcore' => 900]);

        // ACT
        Carbon::setTestNow(Carbon::now()->addMinutes(3));
        Event::fake([PlayerSessionHeartbeat::class]);
        sendHeartbeat($user->fresh(), $game, $gameHash, 'After Points Change');
        app(PlayerSessionBufferService::class)->flushToDatabase();

        // ASSERT
        Event::assertNotDispatched(PlayerSessionHeartbeat::class);

        $playerAchievementSet->refresh();
        expect($playerAchievementSet->time_taken)->toEqual(720);
        expect($playerAchievementSet->time_taken_hardcore)->toEqual(720);
    });

    it('given a same-second duplicate ping, does not add an unchanged session to the pending set', function () {
        // ARRANGE
        [$user, $game, $gameHash] = createPublishedGameWithUser();
        seedBufferedSession($user, $game, $gameHash);

        // ACT
        sendHeartbeat($user, $game, $gameHash, 'Same Second');

        // ASSERT
        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        expect((int) Redis::sismember('player-session-buffer:pending', "{$user->id}:{$game->id}"))->toEqual(0);
    });

    it('given the buffer feature flag is off, writes each heartbeat to the database without buffering', function () {
        // ARRANGE
        config(['feature.player_session_buffer' => false]);
        [$user, $game, $gameHash] = createPublishedGameWithUser();

        $session = seedBufferedSession($user, $game, $gameHash, 'Title Screen');
        Carbon::setTestNow(Carbon::now()->addMinutes(3));

        // ACT
        sendHeartbeat($user, $game, $gameHash, 'Level 1-1');

        // ASSERT
        $sessionKey = app(PlayerSessionBufferService::class)->buildSessionKey($user->id, $game->id);
        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        expect((int) Redis::exists($sessionKey))->toEqual(0);

        $session->refresh();
        expect($session->duration)->toEqual(3);
        expect($session->rich_presence)->toEqual('Level 1-1');
    });

    it('given two emulators alternate pings on one game, produces the same playtime as the queued path', function () {
        // ARRANGE
        $runScenario = function (bool $isBufferEnabled): array {
            config(['cache.default' => $isBufferEnabled ? 'redis' : 'array']);
            $startAt = Carbon::parse('2026-12-03 15:00:00');
            Carbon::setTestNow($startAt);

            [$user, $game, $gameHash] = createPublishedGameWithUser();
            seedBufferedSession($user, $game, $gameHash);

            foreach ([2, 3, 4, 5, 6, 7] as $minute) {
                Carbon::setTestNow($startAt->clone()->addMinutes($minute));
                sendHeartbeat($user, $game, $gameHash, "Minute {$minute}", $minute % 2 === 0 ? 'RetroArch/1.19.1' : 'BizHawk/2.9');
            }

            app(PlayerSessionBufferService::class)->flushToDatabase();

            return [
                'playtimeTotal' => PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->value('playtime_total'),
                'durations' => PlayerSession::where('user_id', $user->id)->orderBy('id')->pluck('duration')->all(),
            ];
        };

        // ASSERT
        expect($runScenario(true))->toEqual($runScenario(false));
    });
});
