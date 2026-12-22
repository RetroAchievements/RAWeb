<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Community\Enums\AwardType;
use App\Models\PlayerBadge;
use App\Models\PlayerGame;
use App\Models\StaticData;
use App\Models\System;
use App\Platform\Enums\UnlockMode;
use App\Platform\Events\PlayerBadgeAwarded;
use App\Platform\Events\PlayerBadgeLost;
use App\Platform\Events\PlayerGameBeaten;
use App\Platform\Events\PlayerGameCompleted;

class RevalidateAchievementSetBadgeEligibilityAction
{
    public function execute(PlayerGame $playerGame): void
    {
        // TODO do this for each player_achievement_set as soon as achievement set separation is introduced

        if (!$playerGame->user) {
            return;
        }

        if ($playerGame->game->system_id === System::Events) {
            $playerGame->game->loadMissing('event');
            $this->revalidateEventBadgeEligibility($playerGame);
        } else {
            $beatenStatusChanged = $this->revalidateBeatenBadgeEligibility($playerGame);
            $completionStatusChanged = $this->revalidateCompletionBadgeEligibility($playerGame);

            if ($beatenStatusChanged || $completionStatusChanged) {
                expireGameTopAchievers($playerGame->game->id);
            }
        }
    }

    private function revalidateBeatenBadgeEligibility(PlayerGame $playerGame): bool
    {
        $statusChanged = false;
        $badge = $playerGame->user->playerBadges()
            ->where('award_type', AwardType::GameBeaten)
            ->where('award_key', $playerGame->game->id);
        $casualBadge = (clone $badge)->where('award_tier', UnlockMode::Casual);
        $hardcoreBadge = (clone $badge)->where('award_tier', UnlockMode::Hardcore);

        if ($playerGame->beaten_at === null && $casualBadge->exists()) {
            $this->dispatchBadgeLostEvent($casualBadge->first());
            $casualBadge->delete();

            $statusChanged = true;
        }

        if ($playerGame->beaten_hardcore_at === null && $hardcoreBadge->exists()) {
            $this->dispatchBadgeLostEvent($hardcoreBadge->first());
            $hardcoreBadge->delete();

            $statusChanged = true;
        }

        if ($playerGame->beaten_hardcore_at === null && $playerGame->beaten_at !== null && !$casualBadge->exists()) {
            $badge = AddSiteAward(
                $playerGame->user,
                AwardType::GameBeaten,
                $playerGame->game->id,
                UnlockMode::Casual,
                $playerGame->beaten_at,
            );
            PlayerBadgeAwarded::dispatch($badge);
            PlayerGameBeaten::dispatch($playerGame->user, $playerGame->game);

            $statusChanged = true;
        }

        if ($playerGame->beaten_hardcore_at !== null && !$hardcoreBadge->exists()) {
            $casualBadge->delete();

            $badge = AddSiteAward(
                $playerGame->user,
                AwardType::GameBeaten,
                $playerGame->game->id,
                UnlockMode::Hardcore,
                $playerGame->beaten_hardcore_at,
            );
            PlayerBadgeAwarded::dispatch($badge);
            PlayerGameBeaten::dispatch($playerGame->user, $playerGame->game, true);

            if (!$playerGame->user->unranked_at) {
                $lastBeatenAt = StaticData::query()->value('last_game_hardcore_beaten_at');
                if (!$lastBeatenAt || $playerGame->beaten_hardcore_at->gte($lastBeatenAt)) {
                    StaticData::query()->increment('num_hardcore_game_beaten_awards', 1, [
                        'last_game_hardcore_beaten_game_id' => $playerGame->game->id,
                        'last_game_hardcore_beaten_user_id' => $playerGame->user->id,
                        'last_game_hardcore_beaten_at' => $playerGame->beaten_hardcore_at,
                    ]);
                } else {
                    StaticData::query()->increment('num_hardcore_game_beaten_awards');
                }
            }

            $statusChanged = true;
        }

        return $statusChanged;
    }

    private function revalidateCompletionBadgeEligibility(PlayerGame $playerGame): bool
    {
        $statusChanged = false;
        $badge = $playerGame->user->playerBadges()
            ->where('award_type', AwardType::Mastery)
            ->where('award_key', $playerGame->game->id);
        $casualBadge = (clone $badge)->where('award_tier', UnlockMode::Casual);
        $hardcoreBadge = (clone $badge)->where('award_tier', UnlockMode::Hardcore);

        if ($playerGame->completed_at === null && $casualBadge->exists()) {
            // if the user has at least one unlock for the set, assume there was
            // a revision and do nothing. if they want to get rid of the badge,
            // they can reset one or more of the achievements they have.
            if (!$playerGame->achievements_unlocked && $playerGame->achievements_total) {
                $this->dispatchBadgeLostEvent($casualBadge->first());
                $casualBadge->delete();

                $statusChanged = true;
            }
        }

        if ($playerGame->completed_hardcore_at === null && $hardcoreBadge->exists()) {
            // user has no achievements for the set. if the set is empty, assume it
            // was demoted and keep the badge, otherwise assume they did a full reset
            // and destroy the badge.
            if (!$playerGame->achievements_unlocked && !$playerGame->achievements_unlocked_hardcore && $playerGame->achievements_total) {
                $this->dispatchBadgeLostEvent($hardcoreBadge->first());
                $hardcoreBadge->delete();

                $statusChanged = true;
            }
        }

        if ($playerGame->achievements_total < PlayerBadge::MINIMUM_ACHIEVEMENTS_COUNT_FOR_MASTERY) {
            return $statusChanged;
        }

        if ($playerGame->completed_hardcore_at === null && $playerGame->completed_at !== null && !$casualBadge->exists()) {
            $badge = AddSiteAward(
                $playerGame->user,
                AwardType::Mastery,
                $playerGame->game->id,
                UnlockMode::Casual,
                $playerGame->completed_at,
            );
            PlayerBadgeAwarded::dispatch($badge);
            PlayerGameCompleted::dispatch($playerGame->user, $playerGame->game);

            $statusChanged = true;
        }

        if ($playerGame->completed_hardcore_at !== null && !$hardcoreBadge->exists()) {
            $casualBadge->delete();

            $badge = AddSiteAward(
                $playerGame->user,
                AwardType::Mastery,
                $playerGame->game->id,
                UnlockMode::Hardcore,
                $playerGame->completed_hardcore_at,
            );
            PlayerBadgeAwarded::dispatch($badge);
            PlayerGameCompleted::dispatch($playerGame->user, $playerGame->game, true);

            if (!$playerGame->user->unranked_at) {
                $lastMasteredAt = StaticData::query()->value('last_game_hardcore_mastered_at');
                if (!$lastMasteredAt || $playerGame->completed_hardcore_at->gte($lastMasteredAt)) {
                    StaticData::query()->increment('num_hardcore_mastery_awards', 1, [
                        'last_game_hardcore_mastered_game_id' => $playerGame->game->id,
                        'last_game_hardcore_mastered_user_id' => $playerGame->user->id,
                        'last_game_hardcore_mastered_at' => $playerGame->completed_hardcore_at,
                    ]);
                } else {
                    StaticData::query()->increment('num_hardcore_mastery_awards');
                }
            }

            $statusChanged = true;
        }

        return $statusChanged;
    }

    private function dispatchBadgeLostEvent(PlayerBadge $badge): void
    {
        PlayerBadgeLost::dispatch(
            $badge->user,
            $badge->award_type,
            $badge->award_key,
            $badge->award_tier,
        );
    }

    private function revalidateEventBadgeEligibility(PlayerGame $playerGame): void
    {
        $event = $playerGame->game->event;
        if (!$event) {
            // no event information, just check for all achievement unlocks (legacy event)
            $this->revalidateCompletionBadgeEligibility($playerGame);

            return;
        }

        $expectedAward = $event->awards->sortByDesc('points_required')
            ->where('points_required', '<=', $playerGame->points_hardcore)
            ->first();

        if ($expectedAward) {
            // found an award the user is eligible for
            $expectedTier = $expectedAward->tier_index;
        } elseif ($event->awards->isEmpty()
                && $playerGame->game->achievements_published > 0
                && $playerGame->achievements_unlocked_hardcore === $playerGame->game->achievements_published) {
            // no awards available, award tier 0 if all achievements have been unlocked
            $expectedTier = 0;
        } else {
            // player is not eligible for any awards for the event
            $expectedTier = -1;
        }

        $existingAward = $playerGame->user->playerBadges()->where('award_type', AwardType::Event)
            ->where('award_key', $event->id)
            ->first();
        if ($existingAward) {
            if ($existingAward->award_tier >= $expectedTier) {
                // player already has the appropriate award (or better - never downgrade an award due to resetting)
                return;
            }

            // upgrade the badge, update the awarded_at, and reset any display preference
            // so the user sees the new tier they've just earned.
            $existingAward->award_tier = $expectedTier;
            $existingAward->display_award_tier = null;
            $existingAward->awarded_at = $playerGame->last_unlock_hardcore_at;
            $existingAward->save();
        } else {
            if ($expectedTier === -1) {
                // player doesn't have an award, and isn't due one
                return;
            }

            // new award
            $existingAward = AddSiteAward($playerGame->user, AwardType::Event, $event->id, $expectedTier, $playerGame->last_unlock_hardcore_at);
        }

        PlayerBadgeAwarded::dispatch($existingAward);
    }
}
