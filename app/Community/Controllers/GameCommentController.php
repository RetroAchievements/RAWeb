<?php

declare(strict_types=1);

namespace App\Community\Controllers;

use App\Community\Actions\BuildCommentPageAction;
use App\Models\Game;
use App\Models\GameComment;
use App\Platform\Data\GameData;
use Illuminate\Http\RedirectResponse;
use Inertia\Response as InertiaResponse;

class GameCommentController extends CommentController
{
    public function index(Game $game, BuildCommentPageAction $action): InertiaResponse|RedirectResponse
    {
        $this->authorize('viewAny', [GameComment::class, $game]);

        return $action->execute(
            $game,
            view: 'game/[game]/comments',
            policyClass: GameComment::class,
            entityKey: 'game',
            createEntityData: fn ($g) => GameData::fromGame($g)->include('badgeUrl', 'system'),
        );
    }
}
