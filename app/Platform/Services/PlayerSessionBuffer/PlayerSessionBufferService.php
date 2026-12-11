<?php

declare(strict_types=1);

namespace App\Platform\Services\PlayerSessionBuffer;

use App\Models\GameHash;
use App\Models\PlayerSession;
use App\Platform\Events\PlayerSessionHeartbeat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Throwable;

/**
 * Buffers emulator heartbeats in Redis and flushes them to MariaDB in batches.
 *
 * Each user and game has at most one buffered session. A heartbeat that does not
 * match the buffered session (another hash, another emulator, or a gap of more than
 * 10 minutes) misses and takes the normal queued path, which flushes and seeds again.
 *
 * Keys expire on their own once heartbeats stop. If Redis loses a key early, the
 * next heartbeat misses, and the normal path computes the duration from created_at.
 */
class PlayerSessionBufferService
{
    private const KEY_TTL_SECONDS = 30 * 60;
    private const CHUNK_SIZE = 500;
    private const SESSION_KEY_PREFIX = 'player-session-buffer:session:';
    private const PENDING_SET_KEY = 'player-session-buffer:pending';

    /**
     * Atomic heartbeat update script (see the script header for why Lua is required).
     */
    private const RECORD_HEARTBEAT_SCRIPT_PATH = __DIR__ . '/record-heartbeat.lua';

    /**
     * Cached on the singleton instance to avoid re-reading the Lua script from disk.
     * Particularly helpful for Octane workers.
     */
    private ?string $recordHeartbeatScript = null;

    public function __construct(
        private readonly PlayerSessionBufferWriter $writer,
    ) {
    }

    public function isEnabled(): bool
    {
        return config('feature.player_session_buffer') && config('cache.default') === 'redis';
    }

    public function buildSessionKey(int $userId, int $gameId): string
    {
        return self::SESSION_KEY_PREFIX . $this->buildPendingMember($userId, $gameId);
    }

    /**
     * Returns true when the heartbeat was buffered. False means the caller must
     * take the normal queued path.
     */
    public function recordHeartbeat(PlayerSessionHeartbeat $heartbeat): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $pendingMember = $this->buildPendingMember($heartbeat->user->id, $heartbeat->game->id);
        $sessionKey = self::SESSION_KEY_PREFIX . $pendingMember;
        $timestamp = $heartbeat->timestamp ?? Carbon::now();

        $keysAndArguments = [
            $sessionKey,
            self::PENDING_SET_KEY,
            $pendingMember,
            (string) $timestamp->timestamp,
            mb_substr(utf8_sanitize($heartbeat->message ?? ''), 0, 255, 'UTF-8'),
            (string) $this->resolveEffectiveGameHashId($heartbeat->gameHash),
            sha1($heartbeat->userAgent ?? ''),
            (string) PlayerSession::KEEP_ALIVE_MINUTES,
            (string) self::KEY_TTL_SECONDS,
        ];

        /** @phpstan-ignore-next-line -- PHPStan maps Redis::eval to phpredis signature instead of Laravel's connection wrapper */
        $result = Redis::eval($this->recordHeartbeatScript(), 2, ...$keysAndArguments);

        return (int) $result === 1;
    }

    /**
     * Replace the buffered session for this user and game. Callers must flush
     * first to persist any pending playtime before overwriting the hash.
     *
     * @param list<int> $publishedAchievementSetIds
     */
    public function seedSession(
        PlayerSession $playerSession,
        int $playerGameId,
        ?GameHash $gameHash,
        string $userAgent,
        string $richPresence,
        array $publishedAchievementSetIds,
    ): void {
        if (!$this->isEnabled()) {
            return;
        }

        $sessionKey = $this->buildSessionKey((int) $playerSession->user_id, (int) $playerSession->game_id);
        $fields = [
            'session_id' => $playerSession->id,
            'user_id' => $playerSession->user_id,
            'game_id' => $playerSession->game_id,
            'player_game_id' => $playerGameId,
            'game_hash_id' => $this->resolveEffectiveGameHashId($gameHash),
            'user_agent_hash' => sha1($userAgent),
            'created_at' => $playerSession->created_at->timestamp,
            'duration' => $playerSession->duration,
            'last_heartbeat_at' => $playerSession->rich_presence_updated_at?->timestamp ?? $playerSession->created_at->timestamp,
            'rich_presence' => mb_substr(utf8_sanitize($richPresence), 0, 255, 'UTF-8'),
            'achievement_set_ids' => implode(',', $publishedAchievementSetIds),
        ];

        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        Redis::transaction(function (mixed $transaction) use ($sessionKey, $fields): void {
            $transaction->hmset($sessionKey, $fields);
            $transaction->expire($sessionKey, self::KEY_TTL_SECONDS);
        });
    }

    /**
     * Flush all pending buffered sessions from Redis to MariaDB.
     */
    public function flushToDatabase(): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }

        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        $results = Redis::transaction(function (mixed $transaction): void {
            $transaction->smembers(self::PENDING_SET_KEY);
            $transaction->del(self::PENDING_SET_KEY);
        });

        $pendingMembers = array_map('strval', $results[0] ?? []);
        if (empty($pendingMembers)) {
            return 0;
        }

        /** @var array<int, array<string, string>|false> $hashes */
        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        $hashes = Redis::pipeline(function (mixed $pipe) use ($pendingMembers): void {
            foreach ($pendingMembers as $pendingMember) {
                $pipe->hgetall(self::SESSION_KEY_PREFIX . $pendingMember);
            }
        });

        $sessions = [];
        foreach ($hashes as $hash) {
            $buffered = BufferedPlayerSession::fromRedisHash(is_array($hash) ? $hash : []);
            if ($buffered !== null) {
                $sessions[] = $buffered;
            }
        }

        usort($sessions, fn (BufferedPlayerSession $a, BufferedPlayerSession $b): int => $a->sessionId <=> $b->sessionId);

        $flushedTotal = 0;
        $failedMembers = [];
        $firstException = null;

        // A failing chunk does not stop the chunks after it.
        foreach (array_chunk($sessions, self::CHUNK_SIZE) as $chunk) {
            try {
                $flushedTotal += $this->writer->flushChunk($chunk);
            } catch (Throwable $exception) {
                $firstException ??= $exception;
                foreach ($chunk as $session) {
                    $failedMembers[] = $this->buildPendingMember($session->userId, $session->gameId);
                }
            }
        }

        if ($firstException !== null) {
            /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
            Redis::sadd(self::PENDING_SET_KEY, ...$failedMembers);

            throw $firstException;
        }

        return $flushedTotal;
    }

    /**
     * Flush the buffered session for one user and game before a synchronous DB read or write.
     * The member stays in the pending set. Flushing the same values twice does not add additional playtime.
     */
    public function flushForUserGame(int $userId, int $gameId): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $sessionKey = $this->buildSessionKey($userId, $gameId);

        /** @phpstan-ignore-next-line -- PHPStan doesn't understand Laravel's Redis facade types */
        $buffered = BufferedPlayerSession::fromRedisHash(Redis::hgetall($sessionKey) ?: []);
        if ($buffered !== null) {
            $this->writer->flushChunk([$buffered]);
        }
    }

    private function buildPendingMember(int $userId, int $gameId): string
    {
        return "{$userId}:{$gameId}";
    }

    private function recordHeartbeatScript(): string
    {
        return $this->recordHeartbeatScript ??= file_get_contents(self::RECORD_HEARTBEAT_SCRIPT_PATH)
            ?: throw new RuntimeException('Missing Lua script at ' . self::RECORD_HEARTBEAT_SCRIPT_PATH . '.');
    }

    private function resolveEffectiveGameHashId(?GameHash $gameHash): int
    {
        return ($gameHash === null || $gameHash->isMultiDiscGameHash()) ? 0 : $gameHash->id;
    }
}
