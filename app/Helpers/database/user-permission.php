<?php

use App\Auth\CachedWebApiKeyUserProvider;
use App\Community\Actions\ApproveUserForumPostsAction;
use App\Community\Actions\ProcessDeveloperRoleChangeAction;
use App\Community\Actions\RecalculateForumLatestCommentsAction;
use App\Community\Enums\CommentableType;
use App\Enums\Permissions;
use App\Models\Comment;
use App\Models\Role;
use App\Models\User;
use App\Platform\Events\PlayerRankedStatusChanged;

function SetAccountPermissionsJSON(
    string $actingUsername,
    int $actingUserPermissions,
    string $targetUsername,
    int $targetUserNewPermissions,
): array {
    $retVal = [];

    $targetUser = User::whereName($targetUsername)->first();
    if (!$targetUser) {
        $retVal['Success'] = false;
        $retVal['Error'] = "$targetUsername not found";

        return $retVal;
    }

    $targetUserCurrentPermissions = (int) $targetUser->getAttribute('Permissions');

    $retVal = [
        'DestUser' => $targetUsername,
        'DestPrevPermissions' => $targetUserCurrentPermissions,
        'NewPermissions' => $targetUserNewPermissions,
    ];

    $permissionChangeAllowed = true;

    // Only moderators can change another user's permissions.
    if ($actingUserPermissions < Permissions::Moderator) {
        $permissionChangeAllowed = false;
    }

    // Do not act on users on same or above level.
    if ($targetUserCurrentPermissions >= $actingUserPermissions) {
        $permissionChangeAllowed = false;
    }

    // Do not allow to set role to same or above level.
    if ($targetUserNewPermissions >= $actingUserPermissions) {
        $permissionChangeAllowed = false;
    }

    if (!$permissionChangeAllowed) {
        $retVal['Success'] = false;
        $retVal['Error'] = "$actingUsername ($actingUserPermissions) is trying to set $targetUsername ($targetUserCurrentPermissions) to $targetUserNewPermissions??! Not allowed!";

        return $retVal;
    }

    if ($targetUserNewPermissions === $targetUserCurrentPermissions) {
        $retVal['Success'] = true;

        return $retVal;
    }

    // If the user is being unbanned, clear their `banned_at` timestamp.
    if (
        $targetUserCurrentPermissions < Permissions::Unregistered
        && $targetUserNewPermissions >= Permissions::Unregistered
    ) {
        $targetUser->banned_at = null;
    }
    // Write the new permissions.
    $targetUser->Permissions = $targetUserNewPermissions;

    $targetUser->save();

    if ($targetUserNewPermissions < Permissions::Unregistered) {
        banAccountByUsername($targetUsername, $targetUserNewPermissions);
    }

    $retVal['Success'] = true;

    addArticleComment('Server', CommentableType::UserModeration, $targetUser->id,
        $actingUsername . ' set account type to ' . Permissions::toString($targetUserNewPermissions)
    );

    return $retVal;
}

function setAccountForumPostAuth(User $sourceUser, int $sourcePermissions, User $targetUser, bool $authorize): bool
{
    // $sourceUser is setting $targetUser's forum post permissions.

    if (!$authorize) {
        // This user is a spam user. Remove all their posts and set their account as banned.
        $targetUser->ManuallyVerified = 0;
        $targetUser->forum_verified_at = null;
        $targetUser->saveQuietly();

        // Purge all of the spammer's unauthorized posts.
        $unauthorizedPosts = $targetUser->forumPosts()->where(function ($query) {
            $query->whereNull('authorized_at')
                ->orWhere('is_authorized', 0);
        });
        $affectedTopicIds = (clone $unauthorizedPosts)->pluck('forum_topic_id');
        $unauthorizedPosts->delete();
        (new RecalculateForumLatestCommentsAction())->execute($affectedTopicIds);

        $priorDeveloperRole = match (true) {
            $targetUser->hasRole(Role::DEVELOPER) => Role::DEVELOPER,
            $targetUser->hasRole(Role::DEVELOPER_JUNIOR) => Role::DEVELOPER_JUNIOR,
            default => null,
        };

        // Also ban the spammy user!
        SetAccountPermissionsJSON($sourceUser->username, $sourcePermissions, $targetUser->username, Permissions::Spam);
        $targetUser->roles()->detach();

        $targetUser->refresh();
        (new ProcessDeveloperRoleChangeAction())->execute($targetUser, $priorDeveloperRole, null, $sourceUser);

        return true;
    }

    // This user is not a spam user. Authorize all their posts and set their account to verified.
    (new ApproveUserForumPostsAction())->execute($targetUser);

    addArticleComment('Server', CommentableType::UserModeration, $targetUser->id,
        $sourceUser->display_name . ' authorized user\'s forum posts'
    );

    // SUCCESS! Upgraded $user to allow forum posts, authorised by $sourceUser ($sourcePermissions)
    return true;
}

/**
 * APIKey doesn't have to be reset -> permission >= Registered
 *
 * @deprecated TODO move to filament user management
 */
function banAccountByUsername(string $username, int $permissions): void
{
    $user = User::whereName($username)->first();

    if (!$user) {
        return;
    }

    $user->email_verified_at = null;
    $user->password = null;
    $user->legacy_salted_password = '';
    $user->setAttribute('Permissions', $permissions);
    $user->connect_token = null;
    $user->connect_token_expires_at = null;
    $user->ManuallyVerified = 0;
    $user->forum_verified_at = null;
    $user->motto = '';
    $user->unranked_at = now();
    $oldWebApiKey = $user->web_api_key;
    $user->web_api_key = null;
    $user->is_user_wall_active = false;
    $user->rich_presence = null;
    $user->rich_presence_updated_at = null;
    $user->banned_at = now();
    $user->updated_at = now();

    $user->save();

    CachedWebApiKeyUserProvider::revoke($oldWebApiKey);

    $userComments = Comment::where('user_id', $user->id)->get();
    $userComments->unsearchable();

    removeAvatar($username);
    $user->subscriptions()->delete();

    PlayerRankedStatusChanged::dispatch($user);
}
