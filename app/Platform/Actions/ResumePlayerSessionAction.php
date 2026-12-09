<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Connect\Actions\ResolveAchievementSetsAction;
use App\Models\AchievementSet;
use App\Models\Game;
use App\Models\GameHash;
use App\Models\GameRecentPlayer;
use App\Models\PlayerAchievementSet;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\User;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Events\PlayerSessionResumed;
use App\Platform\Events\PlayerSessionStarted;
use App\Platform\Jobs\UpdatePlayerGameMetricsJob;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ResumePlayerSessionAction
{
    public function execute(
        User $user,
        Game $game,
        ?GameHash $gameHash = null,
        ?string $presence = null,
        ?Carbon $timestamp = null,
        ?string $userAgent = null,
        ?string $ipAddress = null,
        bool $shouldDispatchPlayerGameAttached = true,
    ): PlayerSession {
        $sessionKeepAliveTimeInMinutes = PlayerSession::KEEP_ALIVE_MINUTES;
        $backdatedSessionResurrectionTimeInMinutes = 4 * 60;

        $bufferService = app(PlayerSessionBufferService::class);
        $bufferService->flushForUserGame($user->id, $game->id);

        $isBackdated = ($timestamp && $timestamp->diffInMinutes(Carbon::now(), true) > $sessionKeepAliveTimeInMinutes);

        $timestamp ??= Carbon::now();
        $activeSessionCutoff = $timestamp->clone()->subMinutes($sessionKeepAliveTimeInMinutes);

        /** @var ?PlayerSession $playerSession */
        $playerSession = null;

        // upsert player game and update last played date right away
        $playerGame = app()->make(AttachPlayerGameAction::class)
            ->execute($user, $game, shouldDispatchPlayerGameAttached: $shouldDispatchPlayerGameAttached);
        if (!$playerGame->last_played_at || $timestamp > $playerGame->last_played_at) {
            $playerGame->last_played_at = $timestamp;
            $playerGame->save();
        }

        // Wait until playtime_total is populated (see the UpdatePlayerGameMetricsJob branch below).
        $shouldSeedBuffer = !$isBackdated && $bufferService->isEnabled() && (bool) $playerGame->playtime_total;

        $isMultiDiscGameHash = $gameHash?->isMultiDiscGameHash();

        if ($isBackdated) {
            // timestamp is more than 10 minutes in the past, find the newest session it might
            // belong to. don't worry about matching hash or user agent.
            $playerSession = $user->playerSessions()
                ->where('game_id', $game->id)
                ->where('created_at', '<', $timestamp)
                ->orderByDesc('created_at')
                ->first();
        } else {
            // look for an active session
            $playerSession = $user->playerSessions()
                ->where('game_id', $game->id)
                ->where('rich_presence_updated_at', '>=', $activeSessionCutoff)
                ->where(function ($query) use ($gameHash, $isMultiDiscGameHash) {
                    if ($gameHash && !$isMultiDiscGameHash) {
                        $query->where('game_hash_id', $gameHash->id)
                            ->orWhereNull('game_hash_id');
                    }
                })
                ->where(function ($query) use ($userAgent) {
                    if ($userAgent) {
                        $query->where('user_agent', $userAgent)
                            ->orWhereNull('user_agent');
                    }
                })
                ->orderByDesc('rich_presence_updated_at')
                ->first();
        }

        // As best as we can, we'll try to only write once to the user model.
        $doesUserNeedsUpdate = false;

        if ($user->rich_presence_game_id !== $game->id) {
            $user->rich_presence_game_id = $game->id;
            $doesUserNeedsUpdate = true;
        }

        if ($playerSession) {
            $newDuration = max(1, (int) $timestamp->diffInMinutes($playerSession->created_at, true));

            // if the session was last updated less than 10 minutes ago, extend it.
            $adjustment = $newDuration - $playerSession->duration;
            if ($adjustment < $sessionKeepAliveTimeInMinutes
                || ($isBackdated && $adjustment < $backdatedSessionResurrectionTimeInMinutes)) {
                $shouldExtendPlayTime = $newDuration > $playerSession->duration && (bool) $playerGame->playtime_total;
                $publishedAchievementSetIds = ($shouldExtendPlayTime || $shouldSeedBuffer)
                    ? $this->resolvePublishedAchievementSetIds($playerGame, $gameHash)
                    : [];

                if ($newDuration > $playerSession->duration) {
                    // duration is in minutes, playtimes are in seconds.
                    $adjustment = $adjustment * 60;

                    $playerSession->duration = $newDuration;

                    if ($shouldExtendPlayTime) {
                        // extending an existing session. attempt to keep the playtime metrics
                        // up to date without doing a full regeneration. a full regeneration
                        // will occur after the next unlock.
                        $this->extendPlayTime($playerGame, $playerSession, $publishedAchievementSetIds, $adjustment);
                    } else {
                        // no playtime metrics exist - generate them
                        $playerSession->save(); // ensure job uses updated duration
                        dispatch(new UpdatePlayerGameMetricsJob($user->id, $game->id));
                    }
                }

                if ($timestamp > $playerSession->rich_presence_updated_at) {
                    // rich_presence_updated_at is used to generate playtime stats in
                    // seconds as duration only captures minutes. so update it even if
                    // the rich_presence message isn't being updated.
                    $playerSession->rich_presence_updated_at = $timestamp;

                    if ($presence) {
                        $presence = utf8_sanitize($presence);
                        $playerSession->rich_presence = $presence;
                    }

                    if (!$isBackdated) {
                        // Always update the activity timestamp to keep the user visible
                        // in the active players list, even if no new presence text is provided.
                        $user->rich_presence_updated_at = $timestamp;
                        $doesUserNeedsUpdate = true;

                        if ($presence) {
                            // TODO deprecated, read from last player_sessions entry where needed
                            $user->rich_presence = $presence;
                        }

                        $richPresenceForInsert = $presence ?? $playerSession->rich_presence ?? ('Playing ' . $game->title);
                        $columnsToUpdate = $presence
                            ? ['rich_presence', 'rich_presence_updated_at']
                            : ['rich_presence_updated_at'];

                        $this->upsertGameRecentPlayer($game, $user, $richPresenceForInsert, $timestamp, $columnsToUpdate);
                    }
                }

                if (!$isBackdated) {
                    if ($gameHash && !$playerSession->game_hash_id && !$isMultiDiscGameHash) {
                        $playerSession->game_hash_id = $gameHash->id;
                    }

                    if ($userAgent && !$playerSession->user_agent) {
                        $playerSession->user_agent = $userAgent;
                    }

                    if ($ipAddress && !$playerSession->ip_address) {
                        $playerSession->ip_address = $ipAddress;
                    }
                }

                $playerSession->save(['touch' => true]);

                if ($doesUserNeedsUpdate) {
                    DB::transaction(fn () => $user->saveQuietly(), attempts: 3);
                }

                if (!$isBackdated) {
                    if ($shouldSeedBuffer) {
                        $this->seedSessionBuffer(
                            $bufferService,
                            $playerSession,
                            $playerGame,
                            $gameHash,
                            $userAgent,
                            $publishedAchievementSetIds,
                        );
                    }

                    PlayerSessionResumed::dispatch($user, $game, $presence);
                }

                return $playerSession;
            }
        }

        // provide a default presence for the new session if none was provided
        if (!$presence) {
            $presence = 'Playing ' . $game->title;
        }

        // TODO deprecated, read from last player_sessions entry where needed
        $user->rich_presence = utf8_sanitize($presence);
        $user->rich_presence_updated_at = $timestamp;
        DB::transaction(fn () => $user->saveQuietly(), attempts: 3);

        // create new session
        $playerSession = new PlayerSession([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'game_hash_id' => $gameHash?->id,
            // TODO add game hash set reference as soon as they are in place
            // 'game_hash_set_id' => $game->gameHashSets()->first()->id, // TODO
            'rich_presence' => $presence,
            'rich_presence_updated_at' => $timestamp,
            'duration' => 1, // 1 minute is minimum duration
            'user_agent' => $userAgent,
            'ip_address' => $ipAddress,
        ]);

        $playerSession->created_at = $timestamp;
        $playerSession->save();

        $this->upsertGameRecentPlayer($game, $user, $presence, $timestamp);

        if ($shouldSeedBuffer) {
            $this->seedSessionBuffer(
                $bufferService,
                $playerSession,
                $playerGame,
                $gameHash,
                $userAgent,
                $this->resolvePublishedAchievementSetIds($playerGame, $gameHash),
            );
        }

        PlayerSessionStarted::dispatch($user, $game, $presence);

        return $playerSession;
    }

    /**
     * @param list<int> $publishedAchievementSetIds
     */
    private function extendPlayTime(PlayerGame $playerGame, PlayerSession $playerSession, array $publishedAchievementSetIds, int $adjustment): void
    {
        $playerGame->increment('playtime_total', $adjustment);

        if (!empty($publishedAchievementSetIds)) {
            $baseQuery = PlayerAchievementSet::query()
                ->where('user_id', $playerGame->user_id)
                ->whereIn('achievement_set_id', $publishedAchievementSetIds);

            $baseQuery->clone()
                ->whereNull('completed_at')
                ->increment('time_taken', $adjustment);

            $user = $playerGame->user;
            $shouldAddHardcoreTime = PlayerSession::shouldAddHardcoreTime(
                isHardcoreSession: $playerSession->hardcore === null ? null : (bool) $playerSession->hardcore,
                points: (int) $user->points,
                pointsHardcore: (int) $user->points_hardcore,
            );
            if ($shouldAddHardcoreTime) {
                $baseQuery->clone()
                    ->whereNull('completed_hardcore_at')
                    ->increment('time_taken_hardcore', $adjustment);
            }
        }
    }

    /**
     * @param list<int> $publishedAchievementSetIds
     */
    private function seedSessionBuffer(
        PlayerSessionBufferService $bufferService,
        PlayerSession $playerSession,
        PlayerGame $playerGame,
        ?GameHash $gameHash,
        ?string $userAgent,
        array $publishedAchievementSetIds,
    ): void {
        $bufferService->seedSession(
            $playerSession,
            $playerGame->id,
            $gameHash,
            $userAgent ?? $playerSession->user_agent ?? '',
            $playerSession->rich_presence ?? ('Playing ' . $playerGame->game->title),
            $publishedAchievementSetIds,
        );
    }

    /**
     * @return list<int>
     */
    private function resolvePublishedAchievementSetIds(PlayerGame $playerGame, ?GameHash $gameHash): array
    {
        $activeAchievementSetIds = $gameHash
            ? (new ResolveAchievementSetsAction())->execute($gameHash, $playerGame->user)
                ->pluck('achievement_set_id')
                ->unique()
                ->all()
            : array_filter([$playerGame->game->gameAchievementSets->firstWhere('type', AchievementSetType::Core)?->achievement_set_id]);

        if (empty($activeAchievementSetIds)) {
            return [];
        }

        return AchievementSet::query()
            ->whereIn('id', $activeAchievementSetIds)
            ->whereNotNull('achievements_first_published_at')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Wrapped in a transaction with 3 retries because multiple queue
     * workers may be upserting to this table concurrently, causing deadlocks.
     *
     * @param string[] $columnsToUpdate
     */
    private function upsertGameRecentPlayer(
        Game $game,
        User $user,
        string $richPresence,
        Carbon $timestamp,
        array $columnsToUpdate = ['rich_presence', 'rich_presence_updated_at'],
    ): void {
        DB::transaction(function () use ($game, $user, $richPresence, $timestamp, $columnsToUpdate) {
            GameRecentPlayer::upsert(
                [
                    'game_id' => $game->id,
                    'user_id' => $user->id,
                    'rich_presence' => $richPresence,
                    'rich_presence_updated_at' => $timestamp,
                ],
                ['game_id', 'user_id'],
                $columnsToUpdate,
            );
        }, attempts: 3);
    }
}
