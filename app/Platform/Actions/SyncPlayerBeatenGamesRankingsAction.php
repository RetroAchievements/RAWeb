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

        // Read inside the transaction to recompute from fresh stats on retry
        // and avoid overwriting concurrent stat updates with stale data.
        return DB::transaction(function () use ($userId, $beatenStatTypes) {
            $playerStats = PlayerStat::where('user_id', $userId)
                ->whereIn('type', $beatenStatTypes)
                ->sharedLock()
                ->get();
            $expectedRows = $this->buildExpectedRows($userId, $playerStats);

            $storedRows = PlayerStatRanking::where('user_id', $userId)
                ->whereIn('kind', PlayerStatRankingKind::beatenCases())
                ->get();

            if ($this->matchesStoredRows($storedRows, $expectedRows)) {
                return false;
            }

            PlayerStatRanking::where('user_id', $userId)
                ->whereIn('kind', PlayerStatRankingKind::beatenCases())
                ->delete();

            if (!empty($expectedRows)) {
                $now = now();
                PlayerStatRanking::insert(array_map(
                    fn (array $row) => $row + ['created_at' => $now],
                    array_values($expectedRows),
                ));
            }

            return true;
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

    /**
     * @param Collection<int, PlayerStatRanking> $storedRows
     * @param array<string, array<string, mixed>> $expectedRows
     */
    private function matchesStoredRows(Collection $storedRows, array $expectedRows): bool
    {
        $keyedStoredRows = $storedRows->mapWithKeys(fn (PlayerStatRanking $row) => [
            $this->rowKey($row->system_id, $row->kind->value) => [
                'user_id' => $row->user_id,
                'system_id' => $row->system_id,
                'kind' => $row->kind->value,
                'total' => $row->total,
                'last_game_id' => $row->last_game_id,
                'last_affected_at' => $row->last_affected_at?->toDateTimeString(),
            ],
        ])->all();

        // Comparing counts detects duplicate stored rows that would otherwise collapse into a single key.
        return $storedRows->count() === count($expectedRows) && $keyedStoredRows == $expectedRows;
    }

    private function rowKey(?int $systemId, string $kind): string
    {
        return ($systemId ?? 'overall') . ':' . $kind;
    }
}
