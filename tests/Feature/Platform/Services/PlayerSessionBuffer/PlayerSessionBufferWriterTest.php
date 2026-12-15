<?php

declare(strict_types=1);

use App\Models\AchievementSet;
use App\Models\Game;
use App\Models\GameRecentPlayer;
use App\Models\PlayerAchievementSet;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\User;
use App\Platform\Services\PlayerSessionBuffer\BufferedPlayerSession;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferWriter;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

uses(RefreshDatabase::class);

function makeBufferedSession(
    PlayerSession $session,
    PlayerGame $playerGame,
    int $duration,
    Carbon $lastHeartbeatAt,
    string $richPresence = 'In Level 2',
    array $achievementSetIds = [],
): BufferedPlayerSession {
    return new BufferedPlayerSession(
        sessionId: (int) $session->id,
        userId: (int) $session->user_id,
        gameId: (int) $session->game_id,
        playerGameId: (int) $playerGame->id,
        duration: $duration,
        lastHeartbeatAt: $lastHeartbeatAt->timestamp,
        richPresence: $richPresence,
        achievementSetIds: $achievementSetIds,
    );
}

describe('PlayerSessionBufferWriter', function () {
    it('given buffered sessions with duration deltas, updates playtime_total, time_taken, and conditionally time_taken_hardcore', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);

        $hardcoreUser = User::factory()->create(['points' => 100, 'points_hardcore' => 500, 'rich_presence_updated_at' => $now->clone()->subMinutes(10)]);
        $softcoreUser = User::factory()->create(['points' => 500, 'points_hardcore' => 100, 'rich_presence_updated_at' => $now->clone()->subMinutes(10)]);

        $hardcorePlayerGame = PlayerGame::factory()->create([
            'user_id' => $hardcoreUser->id,
            'game_id' => $game->id,
            'playtime_total' => 1500,
            'last_played_at' => $now->clone()->subMinutes(5),
        ]);
        $softcorePlayerGame = PlayerGame::factory()->create([
            'user_id' => $softcoreUser->id,
            'game_id' => $game->id,
            'playtime_total' => 1500,
            'last_played_at' => $now->clone()->subMinutes(5),
        ]);

        $hardcoreSession = PlayerSession::factory()->create([
            'user_id' => $hardcoreUser->id,
            'game_id' => $game->id,
            'duration' => 25,
            'hardcore' => null,
            'rich_presence' => 'World 1',
            'rich_presence_updated_at' => $now->clone()->subMinutes(5),
            'created_at' => $now->clone()->subMinutes(30),
        ]);
        $softcoreSession = PlayerSession::factory()->create([
            'user_id' => $softcoreUser->id,
            'game_id' => $game->id,
            'duration' => 25,
            'hardcore' => null,
            'rich_presence' => 'World 1',
            'rich_presence_updated_at' => $now->clone()->subMinutes(5),
            'created_at' => $now->clone()->subMinutes(30),
        ]);

        $unfinishedSet = AchievementSet::factory()->create([
            'achievements_first_published_at' => $now->clone()->subDays(5),
        ]);
        $completedSet = AchievementSet::factory()->create([
            'achievements_first_published_at' => $now->clone()->subDays(5),
        ]);

        $hardcoreUnfinished = PlayerAchievementSet::create([
            'user_id' => $hardcoreUser->id,
            'achievement_set_id' => $unfinishedSet->id,
            'time_taken' => 1000,
            'time_taken_hardcore' => 1000,
        ]);
        $hardcoreCompleted = PlayerAchievementSet::create([
            'user_id' => $hardcoreUser->id,
            'achievement_set_id' => $completedSet->id,
            'time_taken' => 900,
            'time_taken_hardcore' => 900,
            'completed_at' => $now->clone()->subHour(),
            'completed_hardcore_at' => $now->clone()->subHour(),
        ]);
        $softcoreUnfinished = PlayerAchievementSet::create([
            'user_id' => $softcoreUser->id,
            'achievement_set_id' => $unfinishedSet->id,
            'time_taken' => 1000,
            'time_taken_hardcore' => 1000,
        ]);

        $writer = app(PlayerSessionBufferWriter::class);
        $bufferedSessions = [
            makeBufferedSession(
                $hardcoreSession,
                $hardcorePlayerGame,
                duration: 30,
                lastHeartbeatAt: $now,
                richPresence: 'World 2',
                achievementSetIds: [$unfinishedSet->id, $completedSet->id],
            ),
            makeBufferedSession(
                $softcoreSession,
                $softcorePlayerGame,
                duration: 30,
                lastHeartbeatAt: $now,
                richPresence: 'World 3',
                achievementSetIds: [$unfinishedSet->id],
            ),
        ];

        // ACT
        $flushedCount = $writer->flushChunk($bufferedSessions);

        // ASSERT
        expect($flushedCount)->toEqual(2);

        $hardcoreSession->refresh();
        expect($hardcoreSession->duration)->toEqual(30);
        expect($hardcoreSession->rich_presence)->toEqual('World 2');
        expect($hardcoreSession->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);

        $hardcorePlayerGame->refresh();
        expect($hardcorePlayerGame->playtime_total)->toEqual(1800);
        expect($hardcorePlayerGame->last_played_at->timestamp)->toEqual($now->timestamp);

        $hardcoreUnfinished->refresh();
        expect($hardcoreUnfinished->time_taken)->toEqual(1300);
        expect($hardcoreUnfinished->time_taken_hardcore)->toEqual(1300);

        $hardcoreCompleted->refresh();
        expect($hardcoreCompleted->time_taken)->toEqual(900);
        expect($hardcoreCompleted->time_taken_hardcore)->toEqual(900);

        $softcorePlayerGame->refresh();
        expect($softcorePlayerGame->playtime_total)->toEqual(1800);

        $softcoreUnfinished->refresh();
        expect($softcoreUnfinished->time_taken)->toEqual(1300);
        expect($softcoreUnfinished->time_taken_hardcore)->toEqual(1000);

        $hardcoreUser->refresh();
        expect($hardcoreUser->rich_presence_game_id)->toEqual($game->id);
        expect($hardcoreUser->rich_presence)->toEqual('World 2');
        expect($hardcoreUser->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);

        $recentPlayer = GameRecentPlayer::where('game_id', $game->id)
            ->where('user_id', $hardcoreUser->id)
            ->first();
        expect($recentPlayer)->not->toBeNull();
        expect($recentPlayer->rich_presence)->toEqual('World 2');
        expect($recentPlayer->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);
    });

    it('given the same chunk is flushed twice, adds nothing on the second flush', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create(['points' => 100, 'points_hardcore' => 500]);

        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => 1500,
            'last_played_at' => $now->clone()->subMinutes(5),
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 25,
            'hardcore' => null,
            'rich_presence' => 'World 1',
            'rich_presence_updated_at' => $now->clone()->subMinutes(5),
            'created_at' => $now->clone()->subMinutes(30),
        ]);
        $achievementSet = AchievementSet::factory()->create([
            'achievements_first_published_at' => $now->clone()->subDays(5),
        ]);
        $playerAchievementSet = PlayerAchievementSet::create([
            'user_id' => $user->id,
            'achievement_set_id' => $achievementSet->id,
            'time_taken' => 1000,
            'time_taken_hardcore' => 1000,
        ]);

        $buffered = [
            makeBufferedSession(
                $session,
                $playerGame,
                duration: 30,
                lastHeartbeatAt: $now,
                richPresence: 'World 2',
                achievementSetIds: [$achievementSet->id],
            ),
        ];

        $writer = app(PlayerSessionBufferWriter::class);

        // ACT
        $firstResult = $writer->flushChunk($buffered);
        $secondResult = $writer->flushChunk($buffered);

        // ASSERT
        expect($firstResult)->toEqual(1);
        expect($secondResult)->toEqual(0);

        $playerGame->refresh();
        expect($playerGame->playtime_total)->toEqual(1800);

        $playerAchievementSet->refresh();
        expect($playerAchievementSet->time_taken)->toEqual(1300);
        expect($playerAchievementSet->time_taken_hardcore)->toEqual(1300);
    });

    it('given a user has newer rich presence from another game, does not overwrite user presence', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $olderGame = Game::factory()->create(['system_id' => $system->id]);
        $newerGame = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create([
            'rich_presence_game_id' => $newerGame->id,
            'rich_presence' => 'Playing Newer Game',
            'rich_presence_updated_at' => $now->clone()->addMinutes(2),
        ]);

        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $olderGame->id,
            'playtime_total' => 600,
            'last_played_at' => $now->clone()->subMinutes(5),
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $olderGame->id,
            'duration' => 10,
            'rich_presence' => 'Older Stage',
            'rich_presence_updated_at' => $now->clone()->subMinutes(5),
            'created_at' => $now->clone()->subMinutes(15),
        ]);

        $writer = app(PlayerSessionBufferWriter::class);

        // ACT
        $writer->flushChunk([
            makeBufferedSession(
                $session,
                $playerGame,
                duration: 15,
                lastHeartbeatAt: $now,
                richPresence: 'Older Stage Updated',
            ),
        ]);

        // ASSERT
        $session->refresh();
        expect($session->duration)->toEqual(15);

        $user->refresh();
        expect($user->rich_presence_game_id)->toEqual($newerGame->id);
        expect($user->rich_presence)->toEqual('Playing Newer Game');
        expect($user->rich_presence_updated_at->timestamp)->toEqual($now->clone()->addMinutes(2)->timestamp);
    });

    it('given a buffered session was deleted in MariaDB, skips it without writing anything', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create([
            'rich_presence' => null,
            'rich_presence_updated_at' => null,
        ]);
        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'created_at' => $now->clone()->subMinutes(15),
        ]);
        $buffered = makeBufferedSession($session, $playerGame, duration: 15, lastHeartbeatAt: $now, richPresence: 'Should Not Write');
        $session->delete();

        $writer = app(PlayerSessionBufferWriter::class);

        // ACT
        $flushedCount = $writer->flushChunk([$buffered]);

        // ASSERT
        expect($flushedCount)->toEqual(0);

        $user->refresh();
        expect($user->rich_presence)->toBeNull();
        expect($user->rich_presence_updated_at)->toBeNull();

        $playerGame->refresh();
        expect($playerGame->playtime_total)->toEqual(600);
    });

    it('given the locked session row is hardcore, adds hardcore time even when the user has more casual points', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create(['points' => 500, 'points_hardcore' => 100]);
        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'hardcore' => true,
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
            'created_at' => $now->clone()->subMinutes(12),
        ]);
        $achievementSet = AchievementSet::factory()->create([
            'achievements_first_published_at' => $now->clone()->subDays(5),
        ]);
        $playerAchievementSet = PlayerAchievementSet::create([
            'user_id' => $user->id,
            'achievement_set_id' => $achievementSet->id,
            'time_taken' => 500,
            'time_taken_hardcore' => 500,
        ]);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession(
                $session,
                $playerGame,
                duration: 12,
                lastHeartbeatAt: $now,
                achievementSetIds: [$achievementSet->id],
            ),
        ]);

        // ASSERT
        $playerAchievementSet->refresh();
        expect($playerAchievementSet->time_taken)->toEqual(620);
        expect($playerAchievementSet->time_taken_hardcore)->toEqual(620);
    });

    it('given a hardcore session on a set completed only in casual, adds hardcore time but not casual time', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create(['points' => 100, 'points_hardcore' => 500]);
        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'hardcore' => true,
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
            'created_at' => $now->clone()->subMinutes(12),
        ]);
        $achievementSet = AchievementSet::factory()->create([
            'achievements_first_published_at' => $now->clone()->subDays(5),
        ]);
        $playerAchievementSet = PlayerAchievementSet::create([
            'user_id' => $user->id,
            'achievement_set_id' => $achievementSet->id,
            'time_taken' => 500,
            'time_taken_hardcore' => 500,
            'completed_at' => $now->clone()->subHour(),
        ]);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession(
                $session,
                $playerGame,
                duration: 12,
                lastHeartbeatAt: $now,
                achievementSetIds: [$achievementSet->id],
            ),
        ]);

        // ASSERT
        $playerAchievementSet->refresh();
        expect($playerAchievementSet->time_taken)->toEqual(500);
        expect($playerAchievementSet->time_taken_hardcore)->toEqual(620);
    });

    it('given more achievement set pairs than one update batch can hold, adds each session time to every pair', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $firstPlayerGame = PlayerGame::factory()->create(['user_id' => $firstUser->id, 'game_id' => $game->id]);
        $secondPlayerGame = PlayerGame::factory()->create(['user_id' => $secondUser->id, 'game_id' => $game->id]);
        $firstSession = PlayerSession::factory()->create([
            'user_id' => $firstUser->id,
            'game_id' => $game->id,
            'duration' => 10,
            'hardcore' => true,
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
            'created_at' => $now->clone()->subMinutes(12),
        ]);
        $secondSession = PlayerSession::factory()->create([
            'user_id' => $secondUser->id,
            'game_id' => $game->id,
            'duration' => 10,
            'hardcore' => true,
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
            'created_at' => $now->clone()->subMinutes(12),
        ]);

        $achievementSetIds = AchievementSet::factory()->count(501)->create()->pluck('id')->all(); // !!
        $firstUserSetIds = array_slice($achievementSetIds, 0, 300);
        $secondUserSetIds = array_slice($achievementSetIds, 300);

        $playerAchievementSetRows = [];
        foreach ([$firstUser->id => $firstUserSetIds, $secondUser->id => $secondUserSetIds] as $userId => $setIds) {
            foreach ($setIds as $setId) {
                $playerAchievementSetRows[] = [
                    'user_id' => $userId,
                    'achievement_set_id' => $setId,
                    'time_taken' => 500,
                    'time_taken_hardcore' => 500,
                ];
            }
        }
        PlayerAchievementSet::insert($playerAchievementSetRows);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession(
                $firstSession,
                $firstPlayerGame,
                duration: 12,
                lastHeartbeatAt: $now,
                achievementSetIds: $firstUserSetIds,
            ),
            makeBufferedSession(
                $secondSession,
                $secondPlayerGame,
                duration: 15,
                lastHeartbeatAt: $now,
                achievementSetIds: $secondUserSetIds,
            ),
        ]);

        // ASSERT
        expect(
            PlayerAchievementSet::where('user_id', $firstUser->id)
                ->where('time_taken', 620)
                ->where('time_taken_hardcore', 620)
                ->count()
        )->toEqual(300);
        expect(
            PlayerAchievementSet::where('user_id', $secondUser->id)
                ->where('time_taken', 800)
                ->where('time_taken_hardcore', 800)
                ->count()
        )->toEqual(201);
    });

    it('given the locked session row is casual, does not add hardcore time even when the user has more hardcore points', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create(['points' => 100, 'points_hardcore' => 500]);
        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'hardcore' => false,
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
            'created_at' => $now->clone()->subMinutes(12),
        ]);
        $achievementSet = AchievementSet::factory()->create([
            'achievements_first_published_at' => $now->clone()->subDays(5),
        ]);
        $playerAchievementSet = PlayerAchievementSet::create([
            'user_id' => $user->id,
            'achievement_set_id' => $achievementSet->id,
            'time_taken' => 500,
            'time_taken_hardcore' => 500,
        ]);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession(
                $session,
                $playerGame,
                duration: 12,
                lastHeartbeatAt: $now,
                achievementSetIds: [$achievementSet->id],
            ),
        ]);

        // ASSERT
        $playerAchievementSet->refresh();
        expect($playerAchievementSet->time_taken)->toEqual(620);
        expect($playerAchievementSet->time_taken_hardcore)->toEqual(500);
    });

    it('given duration has not changed, still updates presence and last_played_at', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create([
            'rich_presence' => 'Title Screen',
            'rich_presence_updated_at' => $now->clone()->subSeconds(30),
        ]);
        $playerGame = PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'playtime_total' => 600,
            'last_played_at' => $now->clone()->subSeconds(30),
        ]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'rich_presence' => 'Title Screen',
            'rich_presence_updated_at' => $now->clone()->subSeconds(30),
            'created_at' => $now->clone()->subMinutes(10),
        ]);

        // ACT
        $flushedCount = app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession(
                $session,
                $playerGame,
                duration: 10,
                lastHeartbeatAt: $now,
                richPresence: 'Stage 1',
            ),
        ]);

        // ASSERT
        expect($flushedCount)->toEqual(1);

        $session->refresh();
        expect($session->duration)->toEqual(10);
        expect($session->rich_presence)->toEqual('Stage 1');
        expect($session->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);

        $playerGame->refresh();
        expect($playerGame->playtime_total)->toEqual(600);
        expect($playerGame->last_played_at->timestamp)->toEqual($now->timestamp);

        $user->refresh();
        expect($user->rich_presence)->toEqual('Stage 1');
        expect($user->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);
    });

    it('given rich presence exceeds 255 characters, truncates it before writing to users', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create();
        $playerGame = PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id, 'playtime_total' => 600]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'rich_presence_updated_at' => $now->clone()->subMinute(),
            'created_at' => $now->clone()->subMinutes(10),
        ]);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession($session, $playerGame, duration: 10, lastHeartbeatAt: $now, richPresence: str_repeat('é', 300)),
        ]);

        // ASSERT
        expect(mb_strlen($user->fresh()->rich_presence, 'UTF-8'))->toEqual(255);
    });

    it('given an older recent-player row, replaces its presence with the flushed one', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create();
        $playerGame = PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id, 'playtime_total' => 600]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
            'created_at' => $now->clone()->subMinutes(10),
        ]);
        $recentPlayer = GameRecentPlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'rich_presence' => 'Stage 3',
            'rich_presence_updated_at' => $now->clone()->subMinutes(2),
        ]);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession($session, $playerGame, duration: 12, lastHeartbeatAt: $now, richPresence: 'Stage 4'),
        ]);

        // ASSERT
        $recentPlayer->refresh();
        expect($recentPlayer->rich_presence)->toEqual('Stage 4');
        expect($recentPlayer->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);
    });

    it('given a newer recent-player row from an overlapping flush, keeps the newer presence', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create();
        $playerGame = PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id, 'playtime_total' => 600]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'rich_presence_updated_at' => $now->clone()->subMinutes(3),
            'created_at' => $now->clone()->subMinutes(10),
        ]);
        $recentPlayer = GameRecentPlayer::factory()->create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'rich_presence' => 'Stage 5',
            'rich_presence_updated_at' => $now,
        ]);

        // ACT
        app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession($session, $playerGame, duration: 12, lastHeartbeatAt: $now->clone()->subMinute(), richPresence: 'Stage 4'),
        ]);

        // ASSERT
        $recentPlayer->refresh();
        expect($recentPlayer->rich_presence)->toEqual('Stage 5');
        expect($recentPlayer->rich_presence_updated_at->timestamp)->toEqual($now->timestamp);
    });

    it('given the users presence write fails after the playtime commit, keeps the playtime and reports the error', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);
        Exceptions::fake();

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create([
            'rich_presence' => 'Title Screen',
            'rich_presence_updated_at' => $now->clone()->subMinutes(3),
        ]);
        $playerGame = PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id, 'playtime_total' => 600]);
        $session = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'rich_presence_updated_at' => $now->clone()->subMinutes(3),
            'created_at' => $now->clone()->subMinutes(10),
        ]);

        DB::beforeExecuting(function (string $query) {
            if (str_starts_with(strtolower($query), 'update users')) {
                throw new QueryException('mysql', $query, [], new PDOException('Deadlock found when trying to get lock'));
            }
        });

        // ACT
        $flushedCount = app(PlayerSessionBufferWriter::class)->flushChunk([
            makeBufferedSession($session, $playerGame, duration: 13, lastHeartbeatAt: $now, richPresence: 'Stage 2'),
        ]);

        // ASSERT
        expect($flushedCount)->toEqual(1);
        expect($session->fresh()->duration)->toEqual(13);
        expect($playerGame->fresh()->playtime_total)->toEqual(780);
        expect($user->fresh()->rich_presence)->toEqual('Title Screen');

        Exceptions::assertReported(DeadlockException::class);
    });
});
