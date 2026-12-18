<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Achievement;
use App\Models\AchievementSet;
use App\Models\GameAchievementSet;
use App\Models\PlayerAchievement;
use App\Models\PlayerAchievementSet;
use App\Models\PlayerGame;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Enums\AchievementType;
use App\Platform\Events\PlayerGameMetricsUpdated;
use App\Platform\Jobs\UpdateGameBeatenMetricsJob;
use App\Platform\Jobs\UpdateGamePlayerCountJob;
use App\Platform\Services\PlayerGameActivityService;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferService;
use ErrorException;
use Illuminate\Support\Collection;

class UpdatePlayerGameMetricsAction
{
    public function execute(
        PlayerGame $playerGame,
        bool $silent = false,
        bool $shouldRecalculateAchievementUnlockCounts = true,
    ): void {
        $game = $playerGame->game;
        $user = $playerGame->user;

        if (!$user) {
            return;
        }

        app(PlayerSessionBufferService::class)->flushForUserGame($user->id, $game->id);

        // get total time spent playing the game (and its subsets)
        $activityService = new PlayerGameActivityService();
        $activityService->initialize($playerGame->user, $playerGame->game, withSubsets: true);

        $summary = $activityService->summarize();
        $playerGame->last_played_at = $activityService->lastPlayedAt();
        $playerGame->playtime_total = $summary['totalPlaytime'];

        $gameAchievementSetsQuery = GameAchievementSet::where('game_id', $game->id)
            ->with(['achievementSet.achievements' => function ($q) {
                $q->where('is_promoted', true)
                    ->select(['achievements.id', 'type', 'points', 'points_weighted']);
            }]);
        $gameAchievementSets = $gameAchievementSetsQuery->get();

        if ($gameAchievementSets->count() === 0) {
            // create an empty GameAchievementSet and AchievementSet
            (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($game);
            $gameAchievementSets = $gameAchievementSetsQuery->get();
        }

        // find all achievements for all sets
        $achievementIds = [];
        $coreAchievementSet = null;
        foreach ($gameAchievementSets as $gameAchievementSet) {
            if ($gameAchievementSet->type === AchievementSetType::Core) {
                $coreAchievementSet = $gameAchievementSet->achievementSet;
            }

            foreach ($gameAchievementSet->achievementSet->achievements as $achievement) {
                $achievementIds[] = $achievement->id;
            }
        }

        if (!$coreAchievementSet) {
            throw new ErrorException("No core achievement set found for game $game->id");
        }

        $achievementIds = array_unique($achievementIds);

        // get unlocks for all found achievements
        $achievementsUnlocked = $user->achievements()->whereIn('achievements.id', $achievementIds)
            ->withPivot([
                'unlocked_at',
                'unlocked_hardcore_at',
            ])
            ->select(['achievements.id', 'achievements.game_id', 'points', 'points_weighted'])
            ->get();
        $achievementsUnlockedHardcore = $achievementsUnlocked->filter(fn (Achievement $achievement) => $achievement->pivot->unlocked_hardcore_at !== null);

        // process each set
        $possiblePlayerCountChangeGameIds = [];
        foreach ($gameAchievementSets as $gameAchievementSet) {
            $achievementSet = $gameAchievementSet->achievementSet;
            $setAchievementIds = $achievementSet->achievements->pluck('id');

            $setAchievementsUnlocked = $achievementsUnlocked->filter(fn (Achievement $achievement) => $setAchievementIds->contains($achievement->id));

            // skip subsets the player hasn't touched to avoid creating unnecessary rows
            $isUntouchedSubset = $setAchievementsUnlocked->count() === 0 && $achievementSet !== $coreAchievementSet;
            if ($isUntouchedSubset) {
                $playerAchievementSet = PlayerAchievementSet::where('user_id', $playerGame->user->id)
                    ->where('achievement_set_id', $achievementSet->id)
                    ->first();

                if (!$playerAchievementSet) {
                    continue;
                }
            } else {
                $playerAchievementSet = PlayerAchievementSet::firstOrCreate(
                    [
                        'user_id' => $playerGame->user->id,
                        'achievement_set_id' => $achievementSet->id,
                    ],
                    [
                        'created_at' => $playerGame->created_at,
                    ],
                );
            }
            $setAchievementsUnlockedHardcore = $achievementsUnlockedHardcore->filter(fn (Achievement $achievement) => $setAchievementIds->contains($achievement->id));

            $playerAchievementSet->achievements_unlocked = $setAchievementsUnlocked->count();
            $playerAchievementSet->achievements_unlocked_hardcore = $setAchievementsUnlockedHardcore->count();
            $playerAchievementSet->points = $setAchievementsUnlocked->sum('points');
            $playerAchievementSet->points_hardcore = $setAchievementsUnlockedHardcore->sum('points');
            $playerAchievementSet->points_weighted = $setAchievementsUnlockedHardcore->sum('points_weighted');

            // if the player went from 0 unlocks to non-zero unlocks, they're considered a player for the set.
            // similarly, if they went from non-zero unlocks to zero unlocks, they're no longer considered a
            // player for the set. in both cases, we need to update the game player count
            if (($playerAchievementSet->achievements_unlocked > 0 && $playerAchievementSet->getOriginal('achievements_unlocked') < 1)
                || ($playerAchievementSet->achievements_unlocked_hardcore > 0 && $playerAchievementSet->getOriginal('achievements_unlocked_hardcore') < 1)
                || ($playerAchievementSet->achievements_unlocked < 1 && $playerAchievementSet->getOriginal('achievements_unlocked') > 0)
                || ($playerAchievementSet->achievements_unlocked_hardcore < 1 && $playerAchievementSet->getOriginal('achievements_unlocked_hardcore') > 0)) {
                $possiblePlayerCountChangeGameIds[] = $gameAchievementSet->game_id;
            }

            $summary = $activityService->getAchievementSetMetrics($achievementSet);
            $playerAchievementSet->time_taken = $summary['achievementPlaytimeCasual'] ?? 0;
            $playerAchievementSet->time_taken_hardcore = $summary['achievementPlaytimeHardcore'] ?? 0;
            $playerAchievementSet->last_unlock_at = $summary['lastUnlockTimeCasual'];
            $playerAchievementSet->last_unlock_hardcore_at = $summary['lastUnlockTimeHardcore'];

            // if the user has at least one casual unlock, count a later hardcore unlock also as a casual unlock
            if ($playerAchievementSet->last_unlock_at && $playerAchievementSet->last_unlock_hardcore_at > $playerAchievementSet->last_unlock_at) {
                $lastUnlockAt = $playerAchievementSet->last_unlock_at;
                if ($playerAchievementSet->completed_at > $playerAchievementSet->last_unlock_at) {
                    // completed_at was previously set based on a hardcore unlock - use that
                    $playerAchievementSet->last_unlock_at = $playerAchievementSet->completed_at;
                } elseif (!$playerAchievementSet->completed_at) {
                    // game hasn't been completed yet, also count the hardcore unlock as a casual unlock
                    $playerAchievementSet->last_unlock_at = $playerAchievementSet->last_unlock_hardcore_at;
                }

                $playerAchievementSet->time_taken += (int) $playerAchievementSet->last_unlock_at->diffInSeconds($lastUnlockAt, true);
            }

            // update completion progress
            $numSetAchievements = count($setAchievementIds);
            if ($numSetAchievements > 0) {
                $this->updateCompletionMetrics($playerAchievementSet, $playerGame, $numSetAchievements, $achievementSet === $coreAchievementSet);
            } else {
                $playerAchievementSet->completion_percentage = 0.0;
                $playerAchievementSet->completion_percentage_hardcore = 0.0;
            }

            $playerAchievementSet->save();

            // ==========================
            // legacy support until everything is migrated - copy core metrics to the player_game base fields
            if ($achievementSet === $coreAchievementSet) {
                // used by AllAchievementsUnlocked scope on PlayerGame record for suggested games list
                $playerGame->achievements_total = count($setAchievementIds);
                // exposed by BuildFollowedPlayerCompletionAction and used by UpdatePlayerMetricsAction
                $playerGame->achievements_unlocked = $setAchievementsUnlocked->count();
                $playerGame->achievements_unlocked_hardcore = $setAchievementsUnlockedHardcore->count();
                $playerGame->points = $setAchievementsUnlocked->sum('points');
                $playerGame->points_hardcore = $setAchievementsUnlockedHardcore->sum('points');
                // exposed by BuildFollowedPlayerCompletionAction
                $playerGame->achievements_unlocked_softcore = $playerGame->achievements_unlocked - $playerGame->achievements_unlocked_hardcore;
                $playerGame->points_total = $achievementSet->achievements->sum('points');
                // used by UpdatePlayerMetricsAction
                $playerGame->points_weighted = $setAchievementsUnlockedHardcore->sum('points_weighted');
                $playerGame->completion_percentage = $playerAchievementSet->completion_percentage;
                $playerGame->completion_percentage_hardcore = $playerAchievementSet->completion_percentage_hardcore;
            }
            // ==========================
        }

        $playerAchievements = $achievementsUnlocked->where('game_id', $playerGame->game_id)->pluck('pivot');
        $playerGame->first_unlock_at = $playerAchievements->min('unlocked_at');
        $playerGame->last_unlock_at = $playerAchievements->max('unlocked_at');
        $playerGame->last_unlock_hardcore_at = $playerAchievements->max('unlocked_hardcore_at');

        $playerGame->fill($this->beatProgressMetrics($playerGame, $coreAchievementSet, $achievementsUnlocked));

        $beatSummary = $activityService->getBeatProgressMetrics($coreAchievementSet, $playerGame);
        $playerGame->time_to_beat = $beatSummary['beatPlaytimeCasual'];
        $playerGame->time_to_beat_hardcore = $beatSummary['beatPlaytimeHardcore'];
        $shouldUpdateGameBeatenMetrics = $playerGame->isDirty([
            'time_to_beat',
            'time_to_beat_hardcore',
            'completed_at',
            'completed_hardcore_at',
        ]);

        $playerGame->save();

        if (!$silent) {
            PlayerGameMetricsUpdated::dispatch($user, $game);
        }

        if ($shouldUpdateGameBeatenMetrics) {
            dispatch(new UpdateGameBeatenMetricsJob($game->id))->onQueue('game-beaten-metrics');
        }

        foreach ($possiblePlayerCountChangeGameIds as $gameId) {
            dispatch(new UpdateGamePlayerCountJob(
                $gameId,
                shouldRecalculateAchievementUnlockCounts: $shouldRecalculateAchievementUnlockCounts
            ))
                ->onQueue('game-player-count');
        }

        app()->make(RevalidateAchievementSetBadgeEligibilityAction::class)->execute($playerGame);

        expireGameTopAchievers($game->id);
    }

    private function updateCompletionMetrics(PlayerAchievementSet $playerAchievementSet, PlayerGame $playerGame, int $numSetAchievements, bool $isCoreSet): void
    {
        $completionDates = $playerAchievementSet->completion_dates ?? [];
        $completionDatesHardcore = $playerAchievementSet->completion_dates_hardcore ?? [];
        $gameCompletionDates = $playerGame->completion_dates ?? [];
        $gameCompletionDatesHardcore = $playerGame->completion_dates_hardcore ?? [];

        $playerAchievementSet->completion_percentage = $playerAchievementSet->achievements_unlocked / $numSetAchievements;
        $isCompleted = $playerAchievementSet->achievements_unlocked === $numSetAchievements;
        if ($isCompleted) {
            if (!$playerAchievementSet->completed_at) {
                $playerAchievementSet->completed_at = $playerAchievementSet->last_unlock_at;
                if ($playerAchievementSet->completed_at !== null) {
                    array_push($completionDates, $playerAchievementSet->completed_at->toJSON());
                }
            }

            // Sync to PlayerGame independently. This may have been missed if
            // another game's job set PlayerAchievementSet.completed_at first.
            if ($isCoreSet && !$playerGame->completed_at) {
                $playerGame->completed_at = $playerAchievementSet->completed_at;
                if ($playerGame->completed_at !== null) {
                    array_push($gameCompletionDates, $playerGame->completed_at->toJSON());
                }
            }
        } else {
            $playerAchievementSet->completed_at = null;
            if ($isCoreSet) {
                $playerGame->completed_at = null;
            }
        }
        $playerAchievementSet->completion_dates = empty($completionDates) ? null : array_unique($completionDates);

        $playerAchievementSet->completion_percentage_hardcore = $playerAchievementSet->achievements_unlocked_hardcore / $numSetAchievements;
        $isCompletedHardcore = $playerAchievementSet->achievements_unlocked_hardcore === $numSetAchievements;
        if ($isCompletedHardcore) {
            if (!$playerAchievementSet->completed_hardcore_at) {
                $playerAchievementSet->completed_hardcore_at = $playerAchievementSet->last_unlock_hardcore_at;
                if ($playerAchievementSet->completed_hardcore_at !== null) {
                    array_push($completionDatesHardcore, $playerAchievementSet->completed_hardcore_at->toJSON());
                }
            }

            // Sync to PlayerGame independently. This may have been missed if
            // another game's job set PlayerAchievementSet.completed_hardcore_at first.
            if ($isCoreSet && !$playerGame->completed_hardcore_at) {
                $playerGame->completed_hardcore_at = $playerAchievementSet->completed_hardcore_at;
                if ($playerGame->completion_dates_hardcore === null) {
                    $playerGame->completion_dates_hardcore = [];
                }
                if ($playerGame->completed_hardcore_at !== null) {
                    array_push($gameCompletionDatesHardcore, $playerGame->completed_hardcore_at->toJSON());
                }
            }
        } else {
            $playerAchievementSet->completed_hardcore_at = null;
            if ($isCoreSet) {
                $playerGame->completed_hardcore_at = null;
            }
        }
        $playerAchievementSet->completion_dates_hardcore = empty($completionDatesHardcore) ? null : array_unique($completionDatesHardcore);

        if ($isCoreSet) {
            $playerGame->completion_dates = empty($gameCompletionDates) ? null : array_unique($gameCompletionDates);
            $playerGame->completion_dates_hardcore = empty($gameCompletionDatesHardcore) ? null : array_unique($gameCompletionDatesHardcore);
        }
    }

    /**
     * @param Collection<int, Achievement> $achievementsUnlocked
     */
    public function beatProgressMetrics(PlayerGame $playerGame, AchievementSet $coreAchievementSet, Collection $achievementsUnlocked): array
    {
        $progressionAchievementIds = $coreAchievementSet->achievements->where('type', AchievementType::Progression)->pluck('id')->toArray();
        $winConditionIds = $coreAchievementSet->achievements->where('type', AchievementType::WinCondition)->pluck('id')->toArray();

        // If the game has no beaten-tier achievements assigned, it is not considered beatable.
        // Bail.
        if (empty($progressionAchievementIds) && empty($winConditionIds)) {
            return [
                'beaten_at' => null,
                'beaten_hardcore_at' => null,
            ];
        }

        $progressionUnlocks = $achievementsUnlocked->whereIn('id', $progressionAchievementIds)->pluck('pivot');
        $progressionUnlocksHardcore = $progressionUnlocks->filter(fn (PlayerAchievement $playerAchievement) => $playerAchievement->unlocked_hardcore_at !== null);
        $winConditionUnlocks = $achievementsUnlocked->whereIn('id', $winConditionIds)->pluck('pivot');
        $winConditionUnlocksHardcore = $winConditionUnlocks->filter(fn (PlayerAchievement $playerAchievement) => $playerAchievement->unlocked_hardcore_at !== null);
        $progressionUnlocksCasualCount = $progressionUnlocks->count();
        $progressionUnlocksHardcoreCount = $progressionUnlocksHardcore->count();
        $winConditionUnlocksCasualCount = $winConditionUnlocks->count();
        $winConditionUnlocksHardcoreCount = $winConditionUnlocksHardcore->count();

        // If there are no Win Condition achievements in the set, the game is considered beaten
        // if the user unlocks all the progression achievements.
        $neededWinConditionAchievements = !empty($winConditionIds) ? 1 : 0;
        $totalProgressions = count($progressionAchievementIds);

        $beatenDates = $playerGame->beaten_dates ?? [];
        $isBeatenCasual =
            $progressionUnlocksCasualCount === $totalProgressions
            && $winConditionUnlocksCasualCount >= $neededWinConditionAchievements;
        if ($isBeatenCasual) {
            $beatenAt = collect([
                $progressionUnlocks->max('unlocked_at'),
                $winConditionUnlocks->min('unlocked_at'),
            ])
                ->filter()
                ->max();
            if ($beatenAt !== null) {
                array_push($beatenDates, $beatenAt->toJSON());
            }
        } else {
            $beatenAt = null;
        }

        $beatenDatesHardcore = $playerGame->beaten_dates_hardcore ?? [];
        $isBeatenHardcore =
            $progressionUnlocksHardcoreCount === $totalProgressions
            && $winConditionUnlocksHardcoreCount >= $neededWinConditionAchievements;
        if ($isBeatenHardcore) {
            $beatenHardcoreAt = collect([
                $progressionUnlocksHardcore->max('unlocked_hardcore_at'),
                $winConditionUnlocksHardcore->min('unlocked_hardcore_at'),
            ])
                ->filter()
                ->max();
            if ($beatenHardcoreAt !== null) {
                array_push($beatenDatesHardcore, $beatenHardcoreAt->toJSON());
            }
        } else {
            $beatenHardcoreAt = null;
        }

        return [
            'beaten_dates' => empty($beatenDates) ? null : array_unique($beatenDates),
            'beaten_dates_hardcore' => empty($beatenDatesHardcore) ? null : array_unique($beatenDatesHardcore),
            'beaten_at' => $beatenAt,
            'beaten_hardcore_at' => $beatenHardcoreAt,
        ];
    }
}
