<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Game;
use App\Models\GameAchievementSet;

class ResolveBackingGameForGamePageAction
{
    public function __construct(
        protected ResolveBackingGameForAchievementSetAction $resolveBackingGameForAchievementSetAction,
    ) {
    }

    /**
     * Resolve the legacy game for the target achievement set.
     * Base sets return $game. Subsets return their separate backing game.
     */
    public function execute(Game $game, ?GameAchievementSet $targetAchievementSet): Game
    {
        if ($targetAchievementSet === null) {
            return $game;
        }

        $backingGameId = $this->resolveBackingGameForAchievementSetAction->execute($targetAchievementSet->achievement_set_id);

        if (!$backingGameId || $backingGameId === $game->id) {
            return $game;
        }

        return Game::findOrFail($backingGameId);
    }
}
