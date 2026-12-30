<?php

namespace App\Platform\Actions;

use App\Community\Enums\AwardType;
use App\Models\Achievement;
use App\Models\AchievementMaintainerUnlock;
use App\Models\Game;
use App\Models\GameAchievementSet;
use App\Models\PlayerBadge;
use App\Models\PlayerProgressReset;
use App\Models\User;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Enums\PlayerProgressResetType;
use App\Platform\Events\PlayerBadgeLost;
use App\Platform\Jobs\UpdateAchievementMetricsJob;
use App\Platform\Jobs\UpdateDeveloperContributionYieldJob;
use App\Platform\Jobs\UpdateGameBeatenMetricsJob;
use App\Platform\Jobs\UpdateGamePlayerCountJob;
use App\Platform\Jobs\UpdatePlayerBeatenGamesStatsJob;
use App\Platform\Jobs\UpdatePlayerGameMetricsJob;
use App\Platform\Jobs\UpdatePlayerMetricsJob;
use Illuminate\Support\Facades\DB;

class ResetPlayerProgressAction
{
    public function execute(User $user, ?int $achievementID = null, ?int $gameID = null): void
    {
        $clause = '';
        if ($achievementID !== null) {
            $clause = "AND ach.id=$achievementID";
        } elseif ($gameID !== null) {
            $clause = "AND ach.game_id=$gameID";
        }

        $affectedAchievements = DB::table('player_achievements')
            ->join('achievements as ach', 'ach.id', '=', 'player_achievements.achievement_id')
            ->join('users as ua', 'ua.id', '=', 'ach.user_id')
            ->where('ach.is_promoted', true)
            ->where('player_achievements.user_id', $user->id)
            ->when($achievementID !== null, fn ($query) => $query->where('ach.id', $achievementID))
            ->when($achievementID === null && $gameID !== null, fn ($query) => $query->where('ach.game_id', $gameID))
            ->groupBy('ach.user_id', 'ach.game_id')
            ->selectRaw('COALESCE(ua.display_name, ua.username) AS Author, ach.game_id AS GameID')
            ->get();

        $affectedGames = collect();
        $authorUsernames = collect();
        foreach ($affectedAchievements as $achievementData) {
            if ($achievementData->Author !== $user->username) {
                $authorUsernames->push($achievementData->Author);
            }
            $affectedGames->push($achievementData->GameID);
        }

        $maintainers = DB::select("
            SELECT DISTINCT COALESCE(ua.display_name, ua.username) AS username
            FROM player_achievements pa
            INNER JOIN achievements ach ON ach.id = pa.achievement_id
            INNER JOIN achievement_maintainers m ON m.achievement_id = ach.id
            INNER JOIN users AS ua ON ua.id = m.user_id
            WHERE ach.is_promoted = 1
                AND pa.user_id = :user_id
                " . $clause . "
                AND COALESCE(pa.unlocked_hardcore_at, pa.unlocked_at) >= m.effective_from
                AND (
                    m.effective_until IS NULL
                    OR COALESCE(pa.unlocked_hardcore_at, pa.unlocked_at) < m.effective_until
                )
                AND ua.id != :user_id2
        ", [
            'user_id' => $user->id,
            'user_id2' => $user->id,
        ]);

        foreach ($maintainers as $maintainer) {
            $authorUsernames->push($maintainer->username);
        }

        if ($achievementID !== null) {
            $playerAchievement = $user->playerAchievements()->where('achievement_id', $achievementID)->first();
            if (!$playerAchievement) {
                // already deleted? do nothing.
                return;
            }

            $achievement = $playerAchievement->achievement;

            // Handle decrement for developer contribution credit before player_achievement deletion.
            if ($achievement->is_promoted) {
                // Check if there's a maintainer unlock record.
                $maintainerUnlock = AchievementMaintainerUnlock::query()
                    ->where('player_achievement_id', $playerAchievement->id)
                    ->first();

                if ($maintainerUnlock) {
                    // Credit was given to the maintainer.
                    $developer = User::find($maintainerUnlock->maintainer_id);
                } else {
                    // Credit was given to the original author.
                    $developer = $achievement->developer;
                }

                if ($developer && $developer->id !== $user->id && !$developer->trashed()) {
                    // Perform a quick incremental decrement.
                    // For resets, we don't need to worry about the
                    // isHardcore flag since we're removing the unlock entirely.
                    (new IncrementDeveloperContributionYieldAction())->execute(
                        $developer,
                        $achievement,
                        $playerAchievement,
                        isUnlock: false
                    );
                }
            }

            // Delete any maintainer unlock records related to this player_achievement entity.
            AchievementMaintainerUnlock::where('player_achievement_id', $playerAchievement->id)->delete();

            if ($achievement->is_promoted) {
                // resetting a published achievement removes the completion/mastery badge.
                // RevalidateAchievementSetBadgeEligibilityAction will be called indirectly
                // from the UpdatePlayerGameMetricsJob, but it does not revoke badges unless
                // all achievements for a game are reset.
                $playerBadge = $user->playerBadges()
                    ->revokedByUnlockReset($playerAchievement, $achievement)
                    ->first();
                if ($playerBadge) {
                    PlayerBadgeLost::dispatch($user, $playerBadge->award_type, $playerBadge->award_key, $playerBadge->award_tier);
                    $playerBadge->delete();
                }
            }
            $playerAchievement->delete();

            // Check if this was the player's last achievement for the game.
            // If it is, we'll create a game reset record.
            // If it's not, we'll create an achievement reset record.
            $remainingAchievements = $user->playerAchievements()
                ->join('achievements', 'player_achievements.achievement_id', '=', 'achievements.id')
                ->where(DB::raw('achievements.game_id'), $achievement->game_id)
                ->where(DB::raw('achievements.is_promoted'), true)
                ->count();

            if ($remainingAchievements === 0) {
                PlayerProgressReset::create([
                    'user_id' => $user->id,
                    'type' => PlayerProgressResetType::Game,
                    'type_id' => $achievement->game_id,
                ]);
            } else {
                PlayerProgressReset::create([
                    'user_id' => $user->id,
                    'type' => PlayerProgressResetType::Achievement,
                    'type_id' => $achievementID,
                ]);
            }
        } elseif ($gameID !== null) {
            $achievementIds = Achievement::where('game_id', $gameID)->pluck('id');

            // Delete any maintainer unlock records related to these player_achievement entities.
            $playerAchievementIds = $user->playerAchievements()->whereIn('achievement_id', $achievementIds)->pluck('id');
            if (!$playerAchievementIds->isEmpty()) {
                AchievementMaintainerUnlock::whereIn('player_achievement_id', $playerAchievementIds)->delete();
            }

            $user->playerAchievements()
                ->whereIn('achievement_id', $achievementIds)
                ->delete();

            // UpdatePlayerGameMetricsAction and RevalidateAchievementSetBadgeEligibilityAction
            // won't revoke beaten/completion status if all the achievements for the game are demoted.
            if (Game::where('id', $gameID)->value('achievements_published') == 0) {
                $playerGame = $user->playerGames()->where('game_id', $gameID)->first();
                if ($playerGame) {
                    $playerGame->beaten_at = null;
                    $playerGame->beaten_hardcore_at = null;
                    $playerGame->completed_at = null;
                    $playerGame->completed_hardcore_at = null;
                    $playerGame->save();
                }

                $achievementSetId = GameAchievementSet::where('game_id', $gameID)->where('type', AchievementSetType::Core)->value('achievement_set_id');
                $playerAchievementSet = $user->playerAchievementSets()->where('achievement_set_id', $achievementSetId)->first();
                if ($playerAchievementSet) {
                    $playerAchievementSet->completed_at = null;
                    $playerAchievementSet->completed_hardcore_at = null;
                    $playerAchievementSet->save();
                }

                $badges = PlayerBadge::where('user_id', $user->id)
                    ->whereIn('award_type', [AwardType::Mastery, AwardType::GameBeaten])
                    ->where('award_key', $gameID)
                    ->get();

                foreach ($badges as $badge) {
                    PlayerBadgeLost::dispatch($user, $badge->award_type, $badge->award_key, $badge->award_tier);
                    $badge->delete();
                }

                expireGameTopAchievers($gameID);
            }

            // Track the game reset.
            PlayerProgressReset::create([
                'user_id' => $user->id,
                'type' => PlayerProgressResetType::Game,
                'type_id' => $gameID,
            ]);
        } else {
            // If we fall into this block, it's because a user's account is being deleted.

            // Delete all maintainer unlock records related to these player_achievement entities.
            AchievementMaintainerUnlock::query()
                ->whereIn('player_achievement_id', function ($query) use ($user) {
                    $query->select('id')->from('player_achievements')->where('user_id', $user->id);
                })
                ->delete();

            // Include games with stored unlocks even if their achievements were later demoted.
            $affectedGames = $affectedGames->merge(
                $user->playerGames()->where('achievements_unlocked', '>', 0)->pluck('game_id')
            );

            $user->playerGames()->forceDelete();
            $user->playerAchievementSets()->forceDelete();

            // Only delete game-related badges (Mastery, GameBeaten, Event) unless the user is already soft deleted.
            if ($user->trashed()) {
                $user->playerBadges()->delete();
            } else {
                $user->playerBadges()
                    ->whereIn('award_type', [AwardType::Mastery, AwardType::GameBeaten, AwardType::Event])
                    ->delete();
            }

            $user->playerAchievements()->delete();
            $user->leaderboardEntries()->delete();

            $user->points_hardcore = 0;
            $user->points = 0;
            $user->points_weighted = 0;
            $user->yield_unlocks = 0;
            $user->yield_points = 0;
            $user->saveQuietly();

            PlayerProgressReset::create([
                'user_id' => $user->id,
                'type' => PlayerProgressResetType::Account,
                'type_id' => null,
            ]);
        }

        // For game-wide or full resets, we need to do full recalculation of affected dev stats.
        // For single achievement resets, we've already handled it incrementally above.
        if ($achievementID === null) {
            $authors = User::query()
                ->where(function ($query) use ($authorUsernames) {
                    $query->whereIn('username', $authorUsernames->unique())
                        ->orWhereIn('display_name', $authorUsernames->unique());
                })
                ->get('id');
            foreach ($authors as $author) {
                dispatch(new UpdateDeveloperContributionYieldJob($author->id));
            }
        }

        $isFullReset = $achievementID === null && $gameID === null;
        $affectedGames = $affectedGames->unique();
        foreach ($affectedGames as $affectedGameID) {
            if (!$isFullReset) {
                // update player game metrics, which decrements the game's player counts if unlocks drop to zero
                dispatch(new UpdatePlayerGameMetricsJob($user->id, $affectedGameID));
            } else {
                // if doing a full reset, explicitly update the player count and the stored
                // beaten and mastery counts for the game, as the player games and player
                // achievement sets records were deleted and thus implicitly zeroed out.
                dispatch(new UpdateGamePlayerCountJob($affectedGameID))->onQueue('game-player-count');
                dispatch(new UpdateGameBeatenMetricsJob($affectedGameID))->onQueue('game-beaten-metrics');
            }
        }

        if ($achievementID !== null) {
            // when resetting a single achievement, the player count won't change, so the
            // metrics for each achievement won't be recalculated. we really only need to
            // recalculate the affected achievement anyway, so do that now.
            dispatch(new UpdateAchievementMetricsJob($achievementID))->onQueue('achievement-metrics');
        }

        if (!$isFullReset) {
            // kept points live outside any single game's metrics, so the
            // player's totals have to be recalculated from scratch.
            dispatch(new UpdatePlayerMetricsJob($user->id))->onQueue('player-metrics');
        }

        dispatch(new UpdatePlayerBeatenGamesStatsJob($user->id));

        $user->saveQuietly();
    }
}
