<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Game;
use App\Models\GameAchievementSet;
use App\Models\User;
use App\Platform\Data\LeaderboardData;
use App\Platform\Services\GameLeaderboardService;
use Illuminate\Support\Collection;

class BuildGamePageAllLeaderboardsPropAction
{
    public function __construct(
        protected GameLeaderboardService $gameLeaderboardService,
        protected ResolveBackingGameForGamePageAction $resolveBackingGameForGamePageAction,
    ) {
    }

    /**
     * @return Collection<int, LeaderboardData>
     */
    public function execute(
        Game $game,
        ?User $user,
        ?GameAchievementSet $targetAchievementSet,
        bool $showUnpublished,
    ): Collection {
        $backingGame = $this->resolveBackingGameForGamePageAction->execute($game, $targetAchievementSet);
        $backingGame->loadMissing(['leaderboards' => fn ($query) => $query->forGamePage()]);

        [$userEntries, $userRanks] = $this->gameLeaderboardService->getUserLeaderboardData($backingGame, $user);

        return $this->gameLeaderboardService->buildLeaderboards(
            $backingGame,
            $user,
            $userEntries,
            $userRanks,
            showUnpublished: $showUnpublished,
        );
    }
}
