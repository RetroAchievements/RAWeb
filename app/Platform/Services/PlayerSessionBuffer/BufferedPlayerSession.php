<?php

declare(strict_types=1);

namespace App\Platform\Services\PlayerSessionBuffer;

use Illuminate\Support\Carbon;

/**
 * This is a read-only DTO for one Redis session hash.
 * `fromRedisHash()` converts raw Redis fields into typed
 * values or returns `null` when `session_id` is absent.
 */
final readonly class BufferedPlayerSession
{
    public string $lastHeartbeatDateTime;

    /**
     * @param list<int> $achievementSetIds
     */
    public function __construct(
        public int $sessionId,
        public int $userId,
        public int $gameId,
        public int $playerGameId,
        public int $duration,
        public int $lastHeartbeatAt,
        public string $richPresence,
        public array $achievementSetIds,
    ) {
        $this->lastHeartbeatDateTime = Carbon::createFromTimestamp($this->lastHeartbeatAt)->toDateTimeString();
    }

    /**
     * @param array<string, string> $hash
     */
    public static function fromRedisHash(array $hash): ?self
    {
        // If session_id is present, every other field is too.
        if (!isset($hash['session_id'])) {
            return null;
        }

        $achievementSetIds = $hash['achievement_set_ids'] === ''
            ? []
            : array_map('intval', explode(',', $hash['achievement_set_ids']));

        return new self(
            sessionId: (int) $hash['session_id'],
            userId: (int) $hash['user_id'],
            gameId: (int) $hash['game_id'],
            playerGameId: (int) $hash['player_game_id'],
            duration: (int) $hash['duration'],
            lastHeartbeatAt: (int) $hash['last_heartbeat_at'],
            richPresence: $hash['rich_presence'],
            achievementSetIds: $achievementSetIds,
        );
    }
}
