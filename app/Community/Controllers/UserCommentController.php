<?php

declare(strict_types=1);

namespace App\Community\Controllers;

use App\Community\Actions\BuildCommentPageAction;
use App\Community\Enums\CommentableType;
use App\Data\UserData;
use App\Models\Comment;
use App\Models\User;
use App\Models\UserComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

class UserCommentController extends CommentController
{
    public function index(User $user, BuildCommentPageAction $action): InertiaResponse|RedirectResponse
    {
        $this->authorize('viewAny', [UserComment::class, $user]);

        return $action->execute(
            $user,
            view: 'user/[user]/comments',
            policyClass: UserComment::class,
            entityKey: 'targetUser',
            createEntityData: fn ($u) => UserData::fromUser($u)->include('id'),
        );
    }

    public function destroyAll(Request $request, int $targetUserId): JsonResponse
    {
        $targetUser = User::findOrFail($targetUserId);
        $this->authorize('clearUserWall', $targetUser);

        Comment::where('commentable_type', CommentableType::User)
            ->where('commentable_id', $targetUser->id)
            ->delete();

        return response()->json(['success' => true]);
    }
}
