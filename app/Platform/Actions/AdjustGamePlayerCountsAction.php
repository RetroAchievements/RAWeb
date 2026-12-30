<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\GameAchievementSet;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Adjusts a game's player counts by a delta and mirrors them to its base achievement set.
 * Always locks the games row before achievement_sets to prevent deadlocks.
 */
class AdjustGamePlayerCountsAction
{
    public function execute(int $gameId, int $totalDelta, int $hardcoreDelta): void
    {
        DB::transaction(function () use ($gameId, $totalDelta, $hardcoreDelta) {
            $now = now();

            $query = DB::table('games')->where('id', $gameId);
            if ($totalDelta === 0 && $hardcoreDelta === 0) {
                // Only touch the game row to backfill null counts when no delta is applied.
                $query->where(fn ($query) => $query->whereNull('players_total')->orWhereNull('players_hardcore'));
            }
            $query->update([
                'players_total' => $this->adjustmentExpression('players_total', $totalDelta),
                'players_hardcore' => $this->adjustmentExpression('players_hardcore', $hardcoreDelta),
                'updated_at' => $now,
            ]);

            // Lock the row to read the latest committed counts rather than an older snapshot.
            $counts = DB::table('games')
                ->where('id', $gameId)
                ->lockForUpdate()
                ->first(['players_total', 'players_hardcore']);
            if (!$counts) {
                return;
            }

            $coreAchievementSetIds = GameAchievementSet::query()
                ->where('game_id', $gameId)
                ->core()
                ->pluck('achievement_set_id');
            if ($coreAchievementSetIds->isEmpty()) {
                return;
            }

            DB::table('achievement_sets')
                ->whereIn('id', $coreAchievementSetIds)
                ->update([
                    'players_total' => $counts->players_total,
                    'players_hardcore' => $counts->players_hardcore,
                    'updated_at' => $now,
                ]);
        }, attempts: 3);
    }

    private function adjustmentExpression(string $column, int $delta): Expression
    {
        if ($delta >= 0) {
            return DB::raw("COALESCE({$column}, 0) + {$delta}");
        }

        // Guard against unsigned integer underflow.
        $decrement = abs($delta);

        return DB::raw("CASE WHEN COALESCE({$column}, 0) > {$decrement} THEN {$column} - {$decrement} ELSE 0 END");
    }
}
