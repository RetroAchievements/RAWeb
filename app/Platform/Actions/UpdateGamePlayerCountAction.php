<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Game;
use App\Models\PlayerGame;
use App\Platform\Enums\AchievementSetType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Recalculates the number of players for a game.
class UpdateGamePlayerCountAction
{
    /**
     * @return bool whether the game's player counts changed
     */
    public function execute(Game $game, bool $shouldLogCorrection = false): bool
    {
        // Prevent overlapping recounts from applying the same delta twice.
        $hasPlayerCountChanged = Cache::lock("game-player-count:{$game->id}", 300)
            ->block(120, fn (): bool => $this->reconcilePlayerCounts($game, $shouldLogCorrection));

        if (!$hasPlayerCountChanged) {
            return false;
        }

        // Refresh unlock percentages and weighted points for all achievements in the set.
        app()->make(UpdateGameAchievementsMetricsAction::class)->execute($game);

        return true;
    }

    private function reconcilePlayerCounts(Game $game, bool $shouldLogCorrection): bool
    {
        $unrankedUserFilter = function ($query) {
            $query->selectRaw('1')
                ->from('unranked_users')
                ->whereColumn('unranked_users.user_id', 'player_games.user_id');
        };

        $totalPlayersQuery = PlayerGame::query()
            ->selectRaw('count(*)')
            ->where('player_games.game_id', $game->id)
            ->where('player_games.achievements_unlocked', '>', 0)
            ->whereNotExists($unrankedUserFilter);

        $hardcorePlayersQuery = PlayerGame::query()
            ->selectRaw('count(*)')
            ->where('player_games.game_id', $game->id)
            ->where('player_games.achievements_unlocked_hardcore', '>', 0)
            ->whereNotExists($unrankedUserFilter);

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $totalPlayersQuery->forceIndex('player_games_game_id_achievements_unlocked_index');
            $hardcorePlayersQuery->forceIndex('player_games_game_id_achievements_unlocked_hardcore_index');
        }

        // Read stored and actual counts in a single query to capture a consistent snapshot.
        $snapshot = DB::table('games')
            ->leftJoin('game_achievement_sets', function ($join) {
                $join->on('game_achievement_sets.game_id', '=', 'games.id')
                    ->where('game_achievement_sets.type', AchievementSetType::Core->value);
            })
            ->leftJoin('achievement_sets', 'achievement_sets.id', '=', 'game_achievement_sets.achievement_set_id')
            ->where('games.id', $game->id)
            ->select([
                'games.players_total',
                'games.players_hardcore',
                'game_achievement_sets.id as core_game_achievement_set_id',
                'achievement_sets.players_total as core_set_players_total',
                'achievement_sets.players_hardcore as core_set_players_hardcore',
            ])
            ->selectSub($totalPlayersQuery, 'actual_total')
            ->selectSub($hardcorePlayersQuery, 'actual_hardcore')
            ->sole();

        $storedTotal = $this->toNullableInt($snapshot->players_total);
        $storedHardcore = $this->toNullableInt($snapshot->players_hardcore);
        $actualTotal = (int) $snapshot->actual_total;
        $actualHardcore = (int) $snapshot->actual_hardcore;
        $coreSetTotal = $this->toNullableInt($snapshot->core_set_players_total);
        $coreSetHardcore = $this->toNullableInt($snapshot->core_set_players_hardcore);

        $hasPlayerCountChanged = $storedTotal !== $actualTotal || $storedHardcore !== $actualHardcore;
        $hasStaleCoreSetCounts = $snapshot->core_game_achievement_set_id !== null
            && ($coreSetTotal !== $storedTotal || $coreSetHardcore !== $storedHardcore);

        $shouldCorrect = $hasPlayerCountChanged || $hasStaleCoreSetCounts;
        if ($shouldCorrect) {
            app()->make(AdjustGamePlayerCountsAction::class)->execute(
                $game->id,
                $actualTotal - ($storedTotal ?? 0),
                $actualHardcore - ($storedHardcore ?? 0),
            );
        }

        // Keep the in-memory model aligned with the reconciled counts for downstream callers.
        $game->forceFill([
            'players_total' => $actualTotal,
            'players_hardcore' => $actualHardcore,
        ])->syncOriginalAttributes(['players_total', 'players_hardcore']);

        if ($shouldLogCorrection && $shouldCorrect) {
            Log::warning('Corrected drifted game player counts', [
                'gameId' => $game->id,
                'storedTotal' => $storedTotal,
                'storedHardcore' => $storedHardcore,
                'actualTotal' => $actualTotal,
                'actualHardcore' => $actualHardcore,
                'coreSetTotal' => $coreSetTotal,
                'coreSetHardcore' => $coreSetHardcore,
            ]);
        }

        return $hasPlayerCountChanged;
    }

    private function toNullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
