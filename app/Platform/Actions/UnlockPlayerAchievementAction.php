<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Achievement;
use App\Models\AchievementMaintainerUnlock;
use App\Models\GameHash;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\Trigger;
use App\Models\User;
use App\Platform\Enums\TriggerableType;
use App\Platform\Events\PlayerAchievementUnlocked;
use App\Platform\Jobs\UnlockPlayerAchievementJob;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

class UnlockPlayerAchievementAction
{
    public function execute(
        User $user,
        Achievement $achievement,
        bool $hardcore,
        ?Carbon $timestamp = null,
        ?User $unlockedBy = null,
        ?GameHash $gameHash = null,
        ?string $userAgent = null,
    ): void {
        $timestamp ??= Carbon::now();

        $achievement->loadMissing('activeMaintainer', 'game.system');
        if (!$achievement->game) {
            throw new Exception('Achievement does not belong to any game');
        }

        if ($gameHash?->isMultiDiscGameHash()) {
            $gameHash = null;
        }

        // also unlock active event achievements associated to the achievement being unlocked
        if ($hardcore && $user->isRanked()) {
            foreach ($achievement->eventAchievements()->active($timestamp)->get() as $eventAchievement) {
                dispatch(new UnlockPlayerAchievementJob($user->id, $eventAchievement->achievement_id, true, $timestamp, $unlockedBy?->id, $gameHash?->id, $userAgent))
                    ->onQueue('player-achievements');
            }
        }

        $playerSession = null;
        if ($unlockedBy || !System::isGameSystem($achievement->game->system_id)) {
            // if it's a manual unlock or a non-game achievement, attach the game
            // but don't generate a session.
            app()->make(AttachPlayerGameAction::class)
                ->execute($user, $achievement->game);
        } else {
            $sessionGame = $gameHash?->game ?? $achievement->game;
            $isUnlockForDifferentHashGame = $sessionGame->id !== $achievement->game->id;

            // make sure to resume the player session which will attach the game to the player, too
            $playerSession = app()->make(ResumePlayerSessionAction::class)
                ->execute(
                    $user,
                    $sessionGame,
                    gameHash: $gameHash,
                    timestamp: $timestamp,
                    userAgent: $userAgent
                );

            // if the gameHash isn't associated with the achievement game, make sure a player_games record
            // exists for the achievement game so points for unlocking the achievement can be captured.
            if ($isUnlockForDifferentHashGame) {
                // this is normally done by ResumePlayerSessionAction, but we just called it with a different game
                app()->make(AttachPlayerGameAction::class)
                    ->execute($user, $achievement->game);
            }
        }

        $unlock = $user->playerAchievements()->firstOrCreate(
            ['achievement_id' => $achievement->id],
            ['trigger_id' => $this->resolveEvaluatedTriggerId($achievement, $playerSession)],
        );

        // determine if the unlock needs to occur
        $alreadyUnlockedInThisMode = false;
        if ($hardcore) {
            if ($unlock->unlocked_hardcore_at !== null) {
                $alreadyUnlockedInThisMode = true;
            } else {
                $unlock->unlocked_hardcore_at = $timestamp;

                if ($unlock->wasRecentlyCreated) {
                    $unlock->unlocked_at = $unlock->unlocked_hardcore_at;
                } else {
                    // Unexpected. If the record was recently created, assume another thread is already handling this.
                    // unlocked_at is the CREATED_AT field for the record.
                    // This assumes that it's impossible to unlock an achievement in hardcore within three seconds of unlocking it in casual.
                    $age = $unlock->unlocked_at->diffInSeconds();
                    if ($age < 3) {
                        Log::info("Ignoring duplicate unlock of achievement {$achievement->id} for user {$user->display_name} unlocked via {$unlock->id} {$age} seconds ago.");

                        return;
                    }
                }
            }
        } else {
            if (!$unlock->wasRecentlyCreated) {
                $alreadyUnlockedInThisMode = true;
            } else {
                $unlock->unlocked_at = $timestamp;
            }
        }

        if ($alreadyUnlockedInThisMode) {
            return;
        }

        // set the unlocked_by, reset if unlocked by player
        $unlock->unlocker_id = $unlockedBy?->id;

        // attach latest player session if it was not a manual unlock
        if ($playerSession) {
            $unlock->player_session_id = $playerSession->id;

            $playerSession->hardcore = $playerSession->hardcore ?: (bool) $unlock->unlocked_hardcore_at;
            $playerSession->save();
        }

        // commit the unlock only if the achievement is promoted or it was a manual unlock
        if ($achievement->is_promoted || $unlockedBy) {
            $unlock->save();

            // Check if this achievement is currently maintained by someone other than the author.
            // If it is, create a maintainer unlock record for quick lookups for writing dev stats.
            if ($achievement->activeMaintainer) {
                AchievementMaintainerUnlock::create([
                    'player_achievement_id' => $unlock->id,
                    'maintainer_id' => $achievement->activeMaintainer->user_id,
                    'achievement_id' => $achievement->id,
                ]);
            }

            // post the unlock notification
            PlayerAchievementUnlocked::dispatch($user, $achievement, $hardcore);
        }
    }

    /**
     * Resolve the logic version the client was most likely running.
     */
    private function resolveEvaluatedTriggerId(Achievement $achievement, ?PlayerSession $playerSession): ?int
    {
        if (!$playerSession?->created_at) {
            return null;
        }

        return Trigger::query()
            ->where('triggerable_type', TriggerableType::Achievement)
            ->where('triggerable_id', $achievement->id)
            ->whereNotNull('version')
            ->where('created_at', '<=', $playerSession->created_at)
            ->orderByDesc('version')
            ->value('id');
    }
}
