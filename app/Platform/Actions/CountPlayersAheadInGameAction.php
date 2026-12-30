<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Achievement;
use Illuminate\Support\Facades\DB;

/**
 * Counts the tracked players who rank ahead of a player in a game.
 * Players rank by points, highest first. Ties go to the player whose last unlock came first.
 * GREATEST() is NULL when either unlock date is NULL, which includes every player without a
 * hardcore unlock, and a NULL date sorts before every date. Players with the same points and
 * last unlock share a rank.
 *
 * To mitigate needing to compare points for every single player in the game, getUnlockRangeForPoints()
 * finds the fewest and most unlocks a player with the given number of points could have. Players
 * below that range cannot have that many points and get skipped. Players within the range might
 * be ahead. $inRangeAheadQuery compares points and last unlock, and it counts only tracked
 * players who are ahead. Players above this range always have more points. $aboveRangeQuery
 * counts them without comparing points, and untracked players are subtracted from this count.
 */
class CountPlayersAheadInGameAction
{
    public function execute(int $gameId, int $points, int $numUnlocks, ?string $lastAward): int
    {
        $ascendingAchievementPoints = Achievement::where('game_id', $gameId)
            ->promoted()
            ->orderBy('points')
            ->pluck('points')
            ->all();

        [$minUnlocksToReach, $maxUnlocksWithin] = $this->getUnlockRangeForPoints($ascendingAchievementPoints, $points);

        if ($numUnlocks < $minUnlocksToReach || $numUnlocks > $maxUnlocksWithin) {
            [$minUnlocksToReach, $maxUnlocksWithin] = [0, PHP_INT_MAX];
        }

        $inRangeAheadQuery = DB::table('player_games')
            ->where('game_id', $gameId)
            ->whereBetween('achievements_unlocked', [$minUnlocksToReach, $maxUnlocksWithin])
            ->where(function ($query) use ($points, $lastAward) {
                $query->where('points', '>', $points);

                if ($lastAward !== null) {
                    $query->orWhere(function ($query) use ($points, $lastAward) {
                        $dateClause = greatestStatement(['last_unlock_hardcore_at', 'last_unlock_at']);

                        $query->where('points', $points)
                            ->whereRaw("($dateClause IS NULL OR $dateClause < ?)", [$lastAward]);
                    });
                }
            })
            ->whereNotExists(function ($query) {
                $query->select('user_id')
                    ->from('unranked_users')
                    ->whereColumn('unranked_users.user_id', 'player_games.user_id');
            });

        $aboveRangeQuery = DB::table('player_games')
            ->where('game_id', $gameId)
            ->where('achievements_unlocked', '>', $maxUnlocksWithin);

        // Enforce a single snapshot.
        return DB::transaction(function () use ($inRangeAheadQuery, $aboveRangeQuery): int {
            $numAheadInRange = $inRangeAheadQuery->count();
            $numAboveRange = (clone $aboveRangeQuery)->count();

            // Top players don't have anyone above the range.
            // Return early to skip the untracked player probe.
            if ($numAboveRange === 0) {
                return $numAheadInRange;
            }

            $untrackedAboveRangeQuery = $aboveRangeQuery
                ->whereIn('user_id', DB::table('unranked_users')->select('user_id'));

            if (DB::connection()->getDriverName() !== 'sqlite') {
                $untrackedAboveRangeQuery->forceIndex('player_games_game_id_user_id_index');
            }

            return $numAheadInRange + $numAboveRange - $untrackedAboveRangeQuery->count();
        });
    }

    /**
     * @param int[] $ascendingAchievementPoints the point value of each promoted achievement, lowest first
     * @return array{int, int}
     */
    private function getUnlockRangeForPoints(array $ascendingAchievementPoints, int $points): array
    {
        if (array_sum($ascendingAchievementPoints) < $points) {
            return [0, PHP_INT_MAX]; // unbounded
        }

        $maxUnlocksWithin = 0;
        $pointsWithin = 0;
        foreach ($ascendingAchievementPoints as $achievementPointValue) {
            if ($pointsWithin + $achievementPointValue > $points) {
                break;
            }

            $pointsWithin += $achievementPointValue;
            $maxUnlocksWithin++;
        }

        $minUnlocksToReach = 0;
        $pointsReached = 0;
        foreach (array_reverse($ascendingAchievementPoints) as $achievementPointValue) {
            if ($pointsReached >= $points) {
                break;
            }

            $pointsReached += $achievementPointValue;
            $minUnlocksToReach++;
        }

        return [$minUnlocksToReach, $maxUnlocksWithin];
    }
}
