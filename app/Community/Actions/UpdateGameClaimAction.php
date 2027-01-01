<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Community\Enums\AwardType;
use App\Community\Enums\ClaimSetType;
use App\Community\Enums\ClaimSpecial;
use App\Community\Enums\ClaimStatus;
use App\Community\Enums\ClaimType;
use App\Community\Enums\CommentableType;
use App\Community\Enums\UserGameListType;
use App\Enums\SetClaimChangeAction;
use App\Models\AchievementSetClaim;
use App\Models\Game;
use App\Models\PlayerBadge;
use App\Models\User;
use App\Models\UserGameListEntry;
use App\Notifications\Achievement\SetAchievementsPublishedNotification;
use App\Notifications\Achievement\SetRevisionNotification;
use App\Platform\Actions\CheckForAchievementSetChangesAction;
use App\Platform\Actions\RevalidateMediaContributionBadgeEligibilityAction;
use App\Support\Alerts\SetClaimChangeAlert;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class UpdateGameClaimAction
{
    public function execute(AchievementSetClaim $claim, array $newValues): void
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $auditMessage = "{$currentUser->display_name} updated {$claim->user->display_name}'s claim.";

        if (array_key_exists('type', $newValues)) {
            $newType = ClaimType::from($newValues['type']);
            if ($claim->claim_type !== $newType) {
                $claim->claim_type = $newType;

                $auditMessage .= " Claim Type: " . $newType->label() . '.';
            }
        }

        if (array_key_exists('set_type', $newValues)) {
            $newSetType = ClaimSetType::from($newValues['set_type']);
            if ($claim->set_type !== $newSetType) {
                $claim->set_type = $newSetType;

                $auditMessage .= " Set Type: " . $newSetType->label() . '.';
            }
        }

        if (array_key_exists('status', $newValues)) {
            $newStatus = ClaimStatus::from($newValues['status']);
            if ($claim->status !== $newStatus) {
                $claim->status = $newStatus;

                $auditMessage .= " Claim Status: " . $newStatus->label() . '.';

                if (!$newStatus->isActive()) {
                    $claim->finished_at = Carbon::now();

                    if ($newStatus === ClaimStatus::Complete) {
                        $this->processCompletedClaim($claim, $currentUser);
                    }
                }
            }
        }

        if (array_key_exists('special', $newValues)) {
            $newSpecial = ClaimSpecial::from($newValues['special']);
            if ($claim->special_type !== $newSpecial) {
                $claim->special_type = $newSpecial;

                $auditMessage .= " Special: " . $newSpecial->label() . '.';
            }
        }

        if (array_key_exists('claimed', $newValues)) {
            $newDate = $newValues['claimed'];
            if ($claim->created_at->notEqualTo($newDate)) {
                $claim->created_at = $newDate;

                $auditMessage .= " Claim Date: $newDate.";
            }
        }

        if (array_key_exists('finished', $newValues)) {
            $newDate = $newValues['finished'];
            if ($claim->finished_at->notEqualTo($newDate)) {
                $claim->finished_at = $newDate;

                $auditMessage .= " End Date: $newDate.";
            }
        }

        if ($claim->isDirty()) {
            $claim->save();

            if ($claim->wasChanged('status')) {
                (new RevalidateMediaContributionBadgeEligibilityAction())->execute($claim->user);
            }

            addArticleComment("Server", CommentableType::SetClaim, $claim->game_id, $auditMessage);
        }
    }

    private function processCompletedClaim(AchievementSetClaim $claim, User $currentUser): void
    {
        addArticleComment("Server", CommentableType::SetClaim, $claim->game_id, "Claim completed by {$currentUser->display_name}");

        // Also complete any collaboration claims.
        $game = Game::find($claim->game_id);
        $game->achievementSetClaims()->active()->update(['status' => $claim->status, 'finished_at' => $claim->finished_at]);

        // create a new AchievementSetVersion
        $versionAfter = null;
        $achievementSet = $game->gameAchievementSets()->core()->first()?->achievementSet;
        if ($achievementSet) {
            $versionAfter = (new CheckForAchievementSetChangesAction())->execute($achievementSet);
        }

        if ($claim->set_type === ClaimSetType::Revision) {
            $newAchievementsAdded = false;
            if ($versionAfter !== null) {
                // Always compare to the version prior to making the claim as new achievements published during
                // the claim may have been captured by the daily CheckForAchievementSetChanges job.
                $versionBefore = $achievementSet->versions()->where('created_at', '<', $claim->created_at)->orderByDesc('version')->first();
                if ($versionBefore === null || $versionAfter->achievements_published > $versionBefore->achievements_published) {
                    $newAchievementsAdded = true;
                }
            }

            if ($newAchievementsAdded) {
                // Send email to users who had previously mastered the set.
                $userAwards = PlayerBadge::with('user')
                    ->where('award_key', $game->id)
                    ->where('award_type', AwardType::Mastery)
                    ->get();

                foreach ($userAwards as $userAward) {
                    if ($userAward->user && !$userAward->user->banned_at) {
                        $userAward->user->notify(new SetRevisionNotification(
                            $game,
                            $userAward->award_tier === 1
                        ));
                    }
                }
            }
        } else {
            $setRequests = UserGameListEntry::where('game_id', $game->id)
                ->where('type', UserGameListType::AchievementSetRequest)
                ->with('user')
                ->get();

            foreach ($setRequests as $setRequest) {
                if ($setRequest->user && !$setRequest->user->banned_at) {
                    $setRequest->user->notify(new SetAchievementsPublishedNotification($game));
                }
            }

            (new QueueAchievementSetReleaseNotificationsAction())->execute($game);
        }

        (new SetClaimChangeAlert(game: $game, user: $currentUser, claim: $claim, action: SetClaimChangeAction::Update))->send();
    }
}
