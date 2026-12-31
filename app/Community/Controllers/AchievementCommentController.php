<?php

declare(strict_types=1);

namespace App\Community\Controllers;

use App\Community\Actions\BuildCommentPageAction;
use App\Models\Achievement;
use App\Models\AchievementComment;
use App\Platform\Data\AchievementData;
use Illuminate\Http\RedirectResponse;
use Inertia\Response as InertiaResponse;

class AchievementCommentController extends CommentController
{
    public function index(Achievement $achievement, BuildCommentPageAction $action): InertiaResponse|RedirectResponse
    {
        $this->authorize('viewAny', [AchievementComment::class, $achievement]);

        return $action->execute(
            $achievement,
            view: 'achievement/[achievement]/comments',
            policyClass: AchievementComment::class,
            entityKey: 'achievement',
            createEntityData: fn ($a) => AchievementData::fromAchievement($a)->include('game.system'),
        );
    }
}
