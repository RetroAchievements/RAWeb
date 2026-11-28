<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Achievement;
use App\Models\EmulatorUserAgent;
use App\Models\PlayerSession;
use App\Models\Trigger;
use App\Models\User;
use App\Platform\Data\CreateAchievementTicketPagePropsData;
use App\Platform\Data\EmulatorData;
use App\Platform\Data\GameHashData;
use App\Platform\Data\TicketCreationSessionData;
use App\Platform\Enums\UnlockMode;
use App\Platform\Services\UserAgentService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class BuildTicketCreationDataAction
{
    /**
     * Sessions shorter than this are treated as a load-and-quit rather than real play, so they do
     * not stand in for what the reporter saw. `player_sessions.duration` is stored in minutes.
     */
    private const MINIMUM_QUALIFYING_SESSION_MINUTES = 5;

    /**
     * Reported issues are almost always from a recent session. Therefore, we'll only show their
     * newest sessions in the list. If it's from an older session, they can fill in the details
     * manually.
     */
    private const MAXIMUM_LISTED_SESSIONS = 5;

    public function __construct(
        private readonly UserAgentService $userAgentService,
    ) {
    }

    public function execute(Achievement $achievement, User $user): CreateAchievementTicketPagePropsData
    {
        $playerAchievement = $user->playerAchievements()
            ->where('achievement_id', $achievement->id)
            ->first();

        $props = CreateAchievementTicketPagePropsData::fromAchievement($achievement, $playerAchievement);

        $this->addSessionRelatedMultisetHashes($props, $achievement, $user);

        $sessionGameIds = $achievement->getRelatedGameIds();

        // The unlock's own session, when we found it, is what the reporter earned the achievement
        // in. Any other session is a later visit and says nothing about how they unlocked it.
        $unlockSession = $playerAchievement?->player_session_id
            ? $user->playerSessions()
                ->whereIn('game_id', $sessionGameIds)
                ->firstWhere('player_sessions.id', $playerAchievement->player_session_id)
            : null;

        $hasHardcoreUnlock = $unlockSession && $playerAchievement?->unlocked_hardcore_at;
        if ($hasHardcoreUnlock || $user->playerSessions()->whereIn('game_id', $sessionGameIds)->whereHardcore(true)->exists()) {
            $props->selectedMode = UnlockMode::Hardcore;
        }

        $playerSessions = $this->findListedSessions($unlockSession, $user, $sessionGameIds);
        if ($playerSessions->isEmpty()) {
            return $props;
        }

        // The newest listed session is the last time the player loaded the logic. A reporter who
        // has loaded the game since a revision already has the new logic.
        $props->didLogicChangeSinceLastPlayed = $this->getDidLogicChangeSinceLastPlayed(
            $achievement,
            $playerSessions->first()->created_at,
        );

        $this->addInactiveEmulators($props->emulators, $user, $sessionGameIds);

        $props->sessions = $this->buildSetupOptions(
            $playerSessions,
            $unlockSession,
            $props->emulators,
            collect($props->gameHashes)->pluck('id'),
        );

        return $props;
    }

    /**
     * @param Collection<int, PlayerSession> $playerSessions
     * @param Collection<int, EmulatorData> $listedEmulators
     * @param Collection<int, int> $listedGameHashIds
     * @return TicketCreationSessionData[]
     */
    private function buildSetupOptions(
        Collection $playerSessions,
        ?PlayerSession $unlockSession,
        Collection $listedEmulators,
        Collection $listedGameHashIds,
    ): array {
        $decodedUserAgents = $playerSessions->mapWithKeys(fn (PlayerSession $playerSession) => [
            $playerSession->id => $this->userAgentService->decode($playerSession->user_agent ?? ''),
        ]);

        $emulatorUserAgents = EmulatorUserAgent::with('emulator')
            ->whereIn('client', $decodedUserAgents->pluck('client')->unique())
            ->get()
            ->keyBy('client');

        return $playerSessions
            ->map(function (PlayerSession $playerSession) use ($decodedUserAgents, $emulatorUserAgents, $listedEmulators, $listedGameHashIds, $unlockSession) {
                $decoded = $decodedUserAgents->get($playerSession->id);

                $emulatorName = $emulatorUserAgents->get($decoded['client'])?->emulator?->name ?? $decoded['client'];
                $listedEmulator = $listedEmulators->first(
                    fn (EmulatorData $emulator) => strcasecmp($emulator->name, $emulatorName) === 0
                );

                // We can't reliably pick for a multi-disc session.
                $isListedGameHash = $listedGameHashIds->contains($playerSession->game_hash_id);

                return new TicketCreationSessionData(
                    id: $playerSession->id,
                    lastPlayedAt: $playerSession->created_at?->copy()->addMinutes($playerSession->duration),
                    isUnlockSession: $playerSession->id === $unlockSession?->id,
                    emulator: $listedEmulator?->name,
                    emulatorVersion: $decoded['clientVersion'] === 'Unknown' ? null : $decoded['clientVersion'],
                    emulatorCore: $decoded['clientVariation'] ?? null,
                    gameHashId: $isListedGameHash ? $playerSession->game_hash_id : null,
                    isHardcore: $playerSession->hardcore === null ? null : (bool) $playerSession->hardcore,
                );
            })
            ->groupBy(fn (TicketCreationSessionData $option) => json_encode([
                $option->emulator,
                $option->emulatorVersion,
                $option->emulatorCore,
                $option->gameHashId,
                $option->isHardcore,
            ]))
            ->map(function (Collection $setupOptions) {
                $option = $setupOptions->firstWhere('isUnlockSession', true) ?? $setupOptions->first();
                $option->lastPlayedAt = $setupOptions->first()->lastPlayedAt;

                return $option;
            })
            ->values()
            ->all();
    }

    /**
     * @param Collection<int, EmulatorData> $emulators
     * @param int[] $sessionGameIds
     */
    private function addInactiveEmulators(Collection &$emulators, User $user, array $sessionGameIds): void
    {
        $userAgents = $user->playerSessions()
            ->whereIn('game_id', $sessionGameIds)
            ->where('duration', '>=', self::MINIMUM_QUALIFYING_SESSION_MINUTES)
            ->select('user_agent')
            ->distinct()
            ->pluck('user_agent');

        $needsOther = false;
        foreach ($userAgents as $userAgent) {
            $decoded = $this->userAgentService->decode($userAgent ?? '');

            if (!$emulators->contains('name', $decoded['client'])) {
                $emulatorUserAgent = EmulatorUserAgent::firstWhere('client', $decoded['client']);
                if (!$emulatorUserAgent) {
                    $needsOther = true;
                } elseif (!$emulators->contains('name', $emulatorUserAgent->emulator->name)) {
                    $emulators->add(EmulatorData::fromEmulator($emulatorUserAgent->emulator));
                }
            }
        }

        if ($needsOther) {
            $emulators->add(new EmulatorData(0, 'Other (please specify in description)'));
        }
    }

    /**
     * @param int[] $sessionGameIds
     * @return Collection<int, PlayerSession>
     */
    private function findListedSessions(
        ?PlayerSession $unlockSession,
        User $user,
        array $sessionGameIds,
    ): Collection {
        $playerSessions = $user->playerSessions()
            ->whereIn('game_id', $sessionGameIds)
            ->where('duration', '>=', self::MINIMUM_QUALIFYING_SESSION_MINUTES)
            ->orderByDesc('created_at')
            ->limit(self::MAXIMUM_LISTED_SESSIONS)
            ->get();

        if ($unlockSession && !$playerSessions->contains('id', $unlockSession->id)) {
            $playerSessions->push($unlockSession);
        }

        return $playerSessions->sortByDesc('created_at')->values();
    }

    /**
     * An emulator fetches achievement logic once, when the game loads. A player can then play for
     * hours, or file a ticket days later, describing behavior the developer has already patched.
     */
    private function getDidLogicChangeSinceLastPlayed(
        Achievement $achievement,
        ?CarbonInterface $lastPlayedAt,
    ): bool {
        $achievement->loadMissing('currentTrigger');
        $currentTrigger = $achievement->currentTrigger;
        if (!$currentTrigger) {
            return false;
        }

        if (!$currentTrigger->created_at || $currentTrigger->created_at->lt(Trigger::VERSIONING_CUTOFF)) {
            return false;
        }

        if (!$lastPlayedAt) {
            return false;
        }

        return $currentTrigger->created_at->gt($lastPlayedAt);
    }

    /**
     * Adds hashes the user has actually used in their sessions,
     * respecting whatever the game's multiset boundaries are.
     */
    private function addSessionRelatedMultisetHashes(
        CreateAchievementTicketPagePropsData $props,
        Achievement $achievement,
        User $user,
    ): void {
        $achievementSet = $achievement->achievementSet;
        if (!$achievementSet) {
            return;
        }

        $allPossibleHashes = (new ResolveAchievementSetGameHashesAction())
            ->execute($achievementSet);

        $existingHashIds = collect($props->gameHashes)->pluck('id')->toArray();

        // Filter to hashes the user has actually used in their own play sessions.
        $userSessionHashIds = $user->playerSessions()
            ->whereIn('game_hash_id', $allPossibleHashes->pluck('id'))
            ->where('duration', '>=', self::MINIMUM_QUALIFYING_SESSION_MINUTES)
            ->distinct()
            ->pluck('game_hash_id');

        $additionalHashes = $allPossibleHashes
            ->whereIn('id', $userSessionHashIds)
            ->whereNotIn('id', $existingHashIds);

        // If we have nothing to append to the list of hashes, bail.
        if ($additionalHashes->isEmpty()) {
            return;
        }

        $allHashes = collect($props->gameHashes)
            ->concat(GameHashData::fromCollection($additionalHashes))
            ->sortBy('id')
            ->values()
            ->all();

        $props->gameHashes = $allHashes;
    }
}
