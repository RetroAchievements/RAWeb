<?php

declare(strict_types=1);

namespace App\Platform\Services;

use App\Models\Game;
use App\Models\PlayerGame;
use App\Models\System;
use App\Models\User;
use App\Platform\Enums\AchievementSetType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class GameTopAchieversService
{
    private Game $game;
    private int $masteryPoints;
    private int $masteryAchievements;

    public function initialize(Game $game): void
    {
        $this->game = $game;
        $this->masteryAchievements = $game->achievements_published ?? 0;
        $this->masteryPoints = $game->points_total ?? 0;
    }

    /**
     * @return Builder<PlayerGame>
     */
    private function baseQuery(): Builder
    {
        return PlayerGame::where('game_id', $this->game->id)
            ->whereNotExists(function ($query) {
                $query->select('user_id')
                    ->from('unranked_users')
                    ->whereColumn('unranked_users.user_id', 'player_games.user_id');
            });
    }

    /**
     * @return Builder<PlayerGame>
     */
    private function masteryQuery(): Builder
    {
        if ($this->masteryAchievements > 0) {
            return $this->baseQuery()->where('achievements_unlocked_hardcore', $this->masteryAchievements);
        }

        return $this->baseQuery()->where('achievements_unlocked_hardcore', '>', '0');
    }

    public function numMasteries(): int
    {
        // We need to use the live count for events because most events award tiered
        // badges, which themselves don't queue any refresh jobs.
        if ($this->game->system_id === System::Events) {
            return $this->masteryQuery()->count();
        }

        // UpdateGameBeatenMetricsAction stores this count from player_achievement_sets for the core set.
        return (int) $this->game->achievementSets()
            ->wherePivot('type', AchievementSetType::Core->value)
            ->value('achievement_sets.times_completed_hardcore');
    }

    /**
     * @return Collection<int, PlayerGame>
     */
    public function recentMasteries(int $count = 10): Collection
    {
        return $this->masteryQuery()->with('user')
            ->orderByDesc('last_unlock_hardcore_at')
            ->limit($count)
            ->get();
    }

    /**
     * @return Collection<int, PlayerGame>
     */
    public function allMasteries(int $offset = 0, int $count = 10): Collection
    {
        return $this->masteryQuery()->with('user')
            ->orderBy('last_unlock_hardcore_at')
            ->offset($offset)
            ->limit($count)
            ->get();
    }

    /**
     * @return Builder<PlayerGame>
     */
    public function highestPointEarnersQuery(): Builder
    {
        $query = $this->baseQuery()->where('achievements_unlocked_hardcore', '>', 0);

        if ($this->masteryPoints === 0) {
            // event with no points. primary sort by number of achievements unlocked.
            $query = $query->orderByDesc('achievements_unlocked_hardcore');
        } else {
            // standard game. primary sort by number of points earned.
            $query = $query->orderByDesc('points_hardcore');
        }

        // For users who have mastered the game, sort by completed_hardcore_at.
        // For others, sort by last_unlock_hardcore_at.
        if ($this->masteryAchievements > 0) {
            $query = $query->orderByRaw("
                CASE 
                    WHEN achievements_unlocked_hardcore = ? THEN completed_hardcore_at
                    ELSE last_unlock_hardcore_at
                END ASC
            ", [$this->masteryAchievements]);
        } else {
            // Just sort by last unlock as a fallback if there's no mastery target.
            $query = $query->orderBy('last_unlock_hardcore_at');
        }

        return $query->with('user');
    }

    /**
     * @return Collection<int, PlayerGame>
     */
    public function highestPointEarners(int $count = 10): Collection
    {
        return $this->highestPointEarnersQuery()
            ->limit($count)
            ->get();
    }

    public function getPoints(PlayerGame $playerGame): int
    {
        if ($this->masteryPoints === 0) {
            return $playerGame->achievements_unlocked_hardcore;
        }

        return $playerGame->points_hardcore;
    }

    public function getRank(PlayerGame $playerGame): int
    {
        $query = $this->highestPointEarnersQuery();

        if ($this->masteryPoints === 0) {
            $query->where('achievements_unlocked_hardcore', '>', $playerGame->achievements_unlocked_hardcore);
        } else {
            $query->where('points_hardcore', '>', $playerGame->points_hardcore);
        }

        return $query->count() + 1;
    }

    public static function expireTopAchieversComponentData(int $gameId): void
    {
        Cache::forget(self::recentMasteriesCacheKey($gameId));
    }

    public function getTopAchieversComponentData(): array
    {
        $numMasteries = $this->numMasteries();
        if ($numMasteries < 10) {
            return [
                $numMasteries,
                $this->convertPlayerGames($this->highestPointEarners()),
            ];
        }

        return [
            $numMasteries,
            $this->cachedRecentMasteries(),
        ];
    }

    /**
     * Cache only the list, not the count. A queued job writes the stored count,
     * and that job can run after a new mastery has already cleared this cache.
     */
    private function cachedRecentMasteries(): array
    {
        $cacheKey = self::recentMasteriesCacheKey($this->game->id);
        $recentMasteries = Cache::get($cacheKey);
        if ($recentMasteries !== null) {
            $userIds = array_column($recentMasteries, 'user_id');
            if (!User::onlyTrashed()->whereIn('id', $userIds)->exists()) {
                return $recentMasteries;
            }
        }

        $recentMasteries = $this->convertPlayerGames($this->recentMasteries());

        // only cache the list once it is full.
        // that way we only have to expire it when there's a new mastery
        // or an achievement gets promoted or demoted.
        if (count($recentMasteries) === 10) {
            Cache::put($cacheKey, $recentMasteries, Carbon::now()->addDays(30));
        }

        return $recentMasteries;
    }

    private static function recentMasteriesCacheKey(int $gameId): string
    {
        return "game:{$gameId}:top-achievers:v5";
    }

    /**
     * @param Collection<int, PlayerGame> $playerGames
     */
    private function convertPlayerGames(Collection $playerGames): array
    {
        $retval = [];
        foreach ($playerGames as $playerGame) {
            if ($playerGame->user_id) {
                $playerGame->loadMissing('user');
            }

            $retval[] = [
                'user_id' => $playerGame->user_id,
                'user_display_name' => $playerGame->user->display_name,
                'user_avatar_url' => $playerGame->user->avatar_url,
                'user_ulid' => $playerGame->user->ulid,
                'achievements_unlocked_hardcore' => $playerGame->achievements_unlocked_hardcore ?? 0,
                'points_hardcore' => $playerGame->points_hardcore ?? 0,
                'last_unlock_hardcore_at' => $playerGame->last_unlock_hardcore_at?->unix() ?? 0,
                'beaten_hardcore_at' => $playerGame->beaten_hardcore_at?->unix() ?? 0,
            ];
        }

        return $retval;
    }
}
