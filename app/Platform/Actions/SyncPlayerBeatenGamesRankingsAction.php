<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\PlayerStat;
use App\Models\PlayerStatRanking;
use App\Platform\Enums\PlayerStatRankingKind;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SyncPlayerBeatenGamesRankingsAction
{
    /**
     * @return bool whether any stored ranking rows were modified
     */
    public function execute(int $userId): bool
    {
        $beatenStatTypes = PlayerStatRankingKind::AllBeaten->statTypes(null);

        return DB::transaction(function () use ($userId, $beatenStatTypes) {
            // Lock stored rows to make concurrent syncs for this player wait.
            // A player with no rows yet gets only gap locks. If two syncs insert at once, one deadlocks and retries.
            $storedRows = PlayerStatRanking::where('user_id', $userId)
                ->whereIn('kind', PlayerStatRankingKind::beatenCases())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Read stats only after taking the ranking lock - without locking them.
            // A waiting sync then reads stats committed by the earlier sync.
            // A locking read here would also lock the player's points stats and block the points jobs.
            // The snapshot starts at the first non-locking read in the transaction.
            // Callers must not run a non-locking read before calling this action.
            // An untracked player's stats can be cleared after this read. The next sweep removes any rows left behind.
            $playerStats = PlayerStat::where('user_id', $userId)
                ->whereIn('type', $beatenStatTypes)
                ->get();
            $expectedRows = $this->buildExpectedRows($userId, $playerStats);

            $hasChanges = false;
            $keptKeys = [];
            $rowIdsToDelete = [];
            foreach ($storedRows as $storedRow) {
                $key = $this->rowKey($storedRow->system_id, $storedRow->kind->value);

                // Delete unexpected rows and duplicate rows after the first per key.
                if (!isset($expectedRows[$key]) || isset($keptKeys[$key])) {
                    $rowIdsToDelete[] = $storedRow->id;
                    continue;
                }

                $keptKeys[$key] = true;
                $storedRow->fill($expectedRows[$key]);
                if ($storedRow->isDirty()) {
                    $storedRow->save();
                    $hasChanges = true;
                }
            }

            if (!empty($rowIdsToDelete)) {
                PlayerStatRanking::whereIn('id', $rowIdsToDelete)->delete();
                $hasChanges = true;
            }

            $rowsToInsert = array_diff_key($expectedRows, $keptKeys);
            if (!empty($rowsToInsert)) {
                $now = now();
                PlayerStatRanking::insert(array_map(
                    fn (array $row) => $row + ['created_at' => $now],
                    array_values($rowsToInsert),
                ));
                $hasChanges = true;
            }

            return $hasChanges;
        }, attempts: 3);
    }

    /**
     * Build expected ranking rows keyed by system and kind for each positive total.
     *
     * @param Collection<int, PlayerStat> $playerStats
     * @return array<string, array<string, mixed>>
     */
    private function buildExpectedRows(int $userId, Collection $playerStats): array
    {
        $rows = [];

        foreach ($playerStats->groupBy(fn (PlayerStat $stat) => $stat->system_id ?? 'overall') as $systemKey => $systemStats) {
            $systemId = $systemKey === 'overall' ? null : (int) $systemKey;

            foreach (PlayerStatRankingKind::beatenCases() as $kind) {
                $kindStats = $systemStats->whereIn('type', $kind->statTypes($systemId));

                $total = (int) $kindStats->sum('value');
                if ($total <= 0) {
                    continue;
                }

                // Attribute the last game to the most recently updated stat.
                $lastAffectedAt = $kindStats->max('stat_updated_at');
                $lastGameId = $kindStats
                    ->filter(fn (PlayerStat $stat) => $stat->stat_updated_at?->equalTo($lastAffectedAt))
                    ->max('last_game_id');

                $rows[$this->rowKey($systemId, $kind->value)] = [
                    'user_id' => $userId,
                    'system_id' => $systemId,
                    'kind' => $kind->value,
                    'total' => $total,
                    'last_game_id' => $lastGameId,
                    'last_affected_at' => $lastAffectedAt?->toDateTimeString(),
                ];
            }
        }

        return $rows;
    }

    private function rowKey(?int $systemId, string $kind): string
    {
        return ($systemId ?? 'overall') . ':' . $kind;
    }
}
