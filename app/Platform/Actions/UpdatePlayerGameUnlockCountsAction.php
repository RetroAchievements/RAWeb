<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\PlayerGame;
use Illuminate\Support\Facades\DB;

class UpdatePlayerGameUnlockCountsAction
{
    private const string NOT_FOUND = 'not-found';
    private const string NEEDS_GAME_LOCK = 'needs-game-lock';
    private const string UPDATED = 'updated';
    private const string UPDATED_PLAYER_COUNTS = 'updated-player-counts';

    /**
     * @return bool whether the game's player counts changed
     */
    public function execute(PlayerGame $playerGame): bool
    {
        // Persist only the unlock columns modified by this run to avoid overwriting newer concurrent updates.
        $dirtyUnlockCounts = array_intersect_key(
            $playerGame->getDirty(),
            array_flip(['achievements_unlocked', 'achievements_unlocked_hardcore']),
        );
        if (empty($dirtyUnlockCounts)) {
            return false;
        }

        // Most updates do not cross zero. Try the fast path without locking the games row first.
        $result = DB::transaction(
            fn (): string => $this->persistUnlockCounts($playerGame, $dirtyUnlockCounts, shouldLockGame: false),
            attempts: 3,
        );

        if ($result === self::NEEDS_GAME_LOCK) {
            $result = DB::transaction(
                fn (): string => $this->persistUnlockCounts($playerGame, $dirtyUnlockCounts, shouldLockGame: true),
                attempts: 3,
            );
        }

        if ($result !== self::NOT_FOUND) {
            // Mark both columns clean to prevent the caller's subsequent save() from overwriting them.
            $playerGame->syncOriginalAttributes(['achievements_unlocked', 'achievements_unlocked_hardcore']);
        }

        return $result === self::UPDATED_PLAYER_COUNTS;
    }

    /**
     * @param array<string, mixed> $dirtyUnlockCounts
     */
    private function persistUnlockCounts(PlayerGame $playerGame, array $dirtyUnlockCounts, bool $shouldLockGame): string
    {
        if ($shouldLockGame) {
            DB::table('games')->where('id', $playerGame->game_id)->lockForUpdate()->value('id');
        }

        // Lock the row to prevent concurrent runs from observing the same zero-crossing.
        $currentRow = DB::table('player_games')
            ->where('id', $playerGame->id)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first(['achievements_unlocked', 'achievements_unlocked_hardcore']);
        if (!$currentRow) {
            return self::NOT_FOUND;
        }

        $currentUnlockedCount = (int) $currentRow->achievements_unlocked;
        $currentUnlockedHardcoreCount = (int) $currentRow->achievements_unlocked_hardcore;

        // Keep the locked row's value for any count this run did not modify.
        $unlockedCount = (int) ($dirtyUnlockCounts['achievements_unlocked'] ?? $currentUnlockedCount);
        $unlockedHardcoreCount = (int) ($dirtyUnlockCounts['achievements_unlocked_hardcore'] ?? $currentUnlockedHardcoreCount);

        $totalDelta = ($unlockedCount > 0) <=> ($currentUnlockedCount > 0);
        $hardcoreDelta = ($unlockedHardcoreCount > 0) <=> ($currentUnlockedHardcoreCount > 0);
        $hasPlayerCountChange = $totalDelta !== 0 || $hardcoreDelta !== 0;

        if ($hasPlayerCountChange && !$shouldLockGame) {
            // Exit before writing to release the player_games lock and retry with the games row locked first.
            return self::NEEDS_GAME_LOCK;
        }

        if (
            $currentUnlockedCount !== $unlockedCount
            || $currentUnlockedHardcoreCount !== $unlockedHardcoreCount
            || $currentRow->achievements_unlocked === null
            || $currentRow->achievements_unlocked_hardcore === null
        ) {
            DB::table('player_games')->where('id', $playerGame->id)->update([
                'achievements_unlocked' => $unlockedCount,
                'achievements_unlocked_hardcore' => $unlockedHardcoreCount,
            ]);
        }

        if (!$hasPlayerCountChange) {
            return self::UPDATED;
        }

        // Hold a shared lock to prevent a concurrent rank change before adjusting player counts.
        $isUnranked = DB::table('unranked_users')
            ->where('user_id', $playerGame->user_id)
            ->sharedLock()
            ->value('id') !== null;
        if ($isUnranked) {
            return self::UPDATED;
        }

        app()->make(AdjustGamePlayerCountsAction::class)
            ->execute($playerGame->game_id, $totalDelta, $hardcoreDelta);

        return self::UPDATED_PLAYER_COUNTS;
    }
}
