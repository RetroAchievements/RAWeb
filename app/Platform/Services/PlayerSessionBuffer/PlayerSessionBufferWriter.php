<?php

declare(strict_types=1);

namespace App\Platform\Services\PlayerSessionBuffer;

use App\Models\GameRecentPlayer;
use App\Models\PlayerSession;
use App\Support\Database\BulkUpdate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDOException;

class PlayerSessionBufferWriter
{
    /**
     * We want short presence writes and low lock counts.
     * This chunk size helps us avoid collisions with single-row users
     * writes such as Connect API logins.
     */
    private const PRESENCE_CHUNK_SIZE = 100;

    /**
     * Writes one chunk of buffered sessions. Playtime goes to player_sessions, player_games,
     * and player_achievement_sets in a single MariaDB transaction.
     *
     * Playtime deltas are "Redis duration minus MariaDB duration", read under a row lock
     * on player_sessions. Flushing the same values twice adds no playtime.
     *
     * Presence on game_recent_players and users is written after that commit, in small
     * batches. Holding hundreds of users row locks inside the playtime transaction
     * deadlocks with single-row users writes. Presence writes are best-effort. A re-flush
     * skips sessions whose timestamps are no longer newer, so a failed batch is reported
     * and the player's next heartbeat corrects it.
     *
     * @param list<BufferedPlayerSession> $sessions
     * @return int the number of sessions that changed
     */
    public function flushChunk(array $sessions): int
    {
        if (empty($sessions)) {
            return 0;
        }

        $now = Carbon::now()->toDateTimeString();

        /** @var array{0: int, 1: array<int, BufferedPlayerSession>} $result */
        $result = DB::transaction(function () use ($sessions, $now): array {
            $lockedSessions = DB::table('player_sessions') // model is intentionally bypassed for performance
                ->whereIn('id', array_column($sessions, 'sessionId'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'duration', 'hardcore', 'rich_presence_updated_at'])
                ->keyBy('id');

            $usersById = DB::table('users') // model is intentionally bypassed for performance
                ->whereIn('id', array_unique(array_column($sessions, 'userId')))
                ->get(['id', 'points', 'points_hardcore'])
                ->keyBy('id');

            $durationBySessionId = [];
            $deltaByPlayerGameId = [];
            $achievementSetDeltas = [];

            /** @var array<int, BufferedPlayerSession> $newerPresenceBySessionId */
            $newerPresenceBySessionId = [];

            foreach ($sessions as $buffered) {
                // A missing row was deleted, for example by an account clear.
                $locked = $lockedSessions->get($buffered->sessionId);
                if ($locked === null) {
                    continue;
                }

                $deltaSeconds = max(0, $buffered->duration - (int) $locked->duration) * 60;
                $isTimestampNewer = $locked->rich_presence_updated_at === null
                    || $buffered->lastHeartbeatAt > Carbon::parse((string) $locked->rich_presence_updated_at)->timestamp;

                if ($deltaSeconds === 0 && !$isTimestampNewer) {
                    continue;
                }

                $durationBySessionId[$buffered->sessionId] = max((int) $locked->duration, $buffered->duration);
                $deltaByPlayerGameId[$buffered->playerGameId] = $deltaSeconds;

                if ($isTimestampNewer) {
                    $newerPresenceBySessionId[$buffered->sessionId] = $buffered;
                }

                if ($deltaSeconds > 0) {
                    $user = $usersById[$buffered->userId];
                    $shouldAddHardcoreTime = PlayerSession::shouldAddHardcoreTime(
                        isHardcoreSession: $locked->hardcore === null ? null : (bool) $locked->hardcore,
                        points: (int) $user->points,
                        pointsHardcore: (int) $user->points_hardcore,
                    );

                    foreach ($buffered->achievementSetIds as $achievementSetId) {
                        $achievementSetDeltas[$buffered->userId][$achievementSetId]['casual'] = ($achievementSetDeltas[$buffered->userId][$achievementSetId]['casual'] ?? 0) + $deltaSeconds;
                        $achievementSetDeltas[$buffered->userId][$achievementSetId]['hardcore'] = ($achievementSetDeltas[$buffered->userId][$achievementSetId]['hardcore'] ?? 0)
                            + ($shouldAddHardcoreTime ? $deltaSeconds : 0);
                    }
                }
            }

            if (empty($durationBySessionId)) {
                return [0, []];
            }

            $this->updatePlayerSessions($durationBySessionId, $newerPresenceBySessionId, $now);
            $this->updatePlayerGames($deltaByPlayerGameId, $newerPresenceBySessionId, $now);
            $this->updatePlayerAchievementSets($achievementSetDeltas, $now);

            return [count($durationBySessionId), $newerPresenceBySessionId];
        }, attempts: 3);

        [$flushedCount, $newerPresenceBySessionId] = $result;

        foreach (array_chunk($newerPresenceBySessionId, self::PRESENCE_CHUNK_SIZE, preserve_keys: true) as $presenceChunk) {
            try {
                DB::transaction(fn () => $this->upsertGameRecentPlayers($presenceChunk), attempts: 3);
                DB::transaction(fn () => $this->updateUsers($presenceChunk, $now), attempts: 3);
            } catch (PDOException $exception) { // also catches DeadlockException, which Laravel throws inside an outer transaction
                // don't fail the entire batch from a single inner failure
                report($exception);
            }
        }

        return $flushedCount;
    }

    /**
     * @param array<int, int> $durationBySessionId
     * @param array<int, BufferedPlayerSession> $newerPresenceBySessionId
     */
    private function updatePlayerSessions(array $durationBySessionId, array $newerPresenceBySessionId, string $now): void
    {
        BulkUpdate::table('player_sessions')
            ->whereIds(array_keys($durationBySessionId))
            ->setById('duration', $durationBySessionId)
            ->setById('rich_presence', array_column($newerPresenceBySessionId, 'richPresence', 'sessionId'))
            ->setById('rich_presence_updated_at', array_column($newerPresenceBySessionId, 'lastHeartbeatDateTime', 'sessionId'))
            ->touch($now)
            ->execute();
    }

    /**
     * @param array<int, int> $deltaByPlayerGameId
     * @param array<int, BufferedPlayerSession> $newerPresenceBySessionId
     */
    private function updatePlayerGames(array $deltaByPlayerGameId, array $newerPresenceBySessionId, string $now): void
    {
        BulkUpdate::table('player_games')
            ->whereIds(array_keys($deltaByPlayerGameId))
            ->incrementById('playtime_total', $deltaByPlayerGameId)
            ->advanceTimestampById('last_played_at', array_column($newerPresenceBySessionId, 'lastHeartbeatDateTime', 'playerGameId'))
            ->touch($now)
            ->execute();
    }

    /**
     * @param array<int, array<int, array{casual: int, hardcore: int}>> $deltas keyed by [userId][achievementSetId]
     */
    private function updatePlayerAchievementSets(array $deltas, string $now): void
    {
        if (empty($deltas)) {
            return;
        }

        $achievementSetIds = array_values(array_unique(array_merge(...array_map('array_keys', array_values($deltas)))));

        $rows = DB::table('player_achievement_sets') // model is intentionally bypassed for performance
            ->whereIn('user_id', array_keys($deltas))
            ->whereIn('achievement_set_id', $achievementSetIds)
            ->get(['id', 'user_id', 'achievement_set_id', 'completed_at', 'completed_hardcore_at']);

        $casualById = [];
        $hardcoreById = [];
        foreach ($rows as $row) {
            $delta = $deltas[(int) $row->user_id][(int) $row->achievement_set_id] ?? null;
            if ($delta === null) {
                continue;
            }

            if ($row->completed_at === null && $delta['casual'] > 0) {
                $casualById[(int) $row->id] = $delta['casual'];
            }

            if ($row->completed_hardcore_at === null && $delta['hardcore'] > 0) {
                $hardcoreById[(int) $row->id] = $delta['hardcore'];
            }
        }

        $ids = array_keys($casualById + $hardcoreById);
        if (empty($ids)) {
            return;
        }

        BulkUpdate::table('player_achievement_sets')
            ->whereIds($ids)
            ->incrementById('time_taken', $casualById)
            ->incrementById('time_taken_hardcore', $hardcoreById)
            ->touch($now)
            ->execute();
    }

    /**
     * @param array<int, BufferedPlayerSession> $newerPresenceBySessionId
     */
    private function upsertGameRecentPlayers(array $newerPresenceBySessionId): void
    {
        $rows = array_map(fn (BufferedPlayerSession $session): array => [
            'game_id' => $session->gameId,
            'user_id' => $session->userId,
            'rich_presence' => $session->richPresence,
            'rich_presence_updated_at' => $session->lastHeartbeatDateTime,
        ], array_values($newerPresenceBySessionId));

        // Keep the newer presence. Overlapping flushes can arrive out of order.
        // rich_presence must be assigned first, because MariaDB applies assignments
        // left to right and the timestamp comparison needs the old timestamp.
        $incomingTimestamp = upsertIncomingValueStatement('rich_presence_updated_at');
        GameRecentPlayer::upsert($rows, ['game_id', 'user_id'], [
            'rich_presence' => DB::raw(ifStatement(
                "$incomingTimestamp > rich_presence_updated_at",
                upsertIncomingValueStatement('rich_presence'),
                'rich_presence',
            )),
            'rich_presence_updated_at' => DB::raw(greatestStatement([$incomingTimestamp, 'rich_presence_updated_at'])),
        ]);
    }

    /**
     * Each user gets the newest presence from this chunk, unless MariaDB already holds
     * a newer one (for example, from a session on another game). Banned users keep the
     * cleared presence written by the ban.
     *
     * @param array<int, BufferedPlayerSession> $newerPresenceBySessionId
     */
    private function updateUsers(array $newerPresenceBySessionId, string $now): void
    {
        /** @var array<int, BufferedPlayerSession> $newestByUserId */
        $newestByUserId = [];
        foreach ($newerPresenceBySessionId as $session) {
            $current = $newestByUserId[$session->userId] ?? null;
            if ($current === null || $session->lastHeartbeatAt > $current->lastHeartbeatAt) {
                $newestByUserId[$session->userId] = $session;
            }
        }

        $timestampByUserId = array_column($newestByUserId, 'lastHeartbeatDateTime', 'userId');

        $presenceByUserId = array_map(
            fn (string $presence): string => mb_substr($presence, 0, 255, 'UTF-8'),
            array_column($newestByUserId, 'richPresence', 'userId'),
        );

        BulkUpdate::table('users') // model is intentionally bypassed for performance
            ->whereIds(array_keys($newestByUserId))
            ->whereNull('banned_at')
            ->whereTimestampOlderThanById('rich_presence_updated_at', $timestampByUserId)
            ->setById('rich_presence_game_id', array_column($newestByUserId, 'gameId', 'userId'))
            ->setById('rich_presence', $presenceByUserId)
            ->setById('rich_presence_updated_at', $timestampByUserId)
            ->touch($now)
            ->execute();
    }
}
