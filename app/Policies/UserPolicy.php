<?php

declare(strict_types=1);

namespace App\Policies;

use App\Community\Enums\Rank;
use App\Exceptions\BannedUserException;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\HandlesAuthorization;
use Spatie\Permission\Models\Role as SpatieRole;

class UserPolicy
{
    use HandlesAuthorization;

    public function manage(User $user): bool
    {
        return $this->requireAdministrativePrivileges($user);
    }

    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Code reviewers may promote, demote, and remove developers and junior
     * developers without needing to ping a moderator. This only grants access to
     * the user list and the roles page in the management app - nothing else.
     */
    public function manageDeveloperRoles(User $user): bool
    {
        return $user->hasRole(Role::CODE_REVIEWER);
    }

    public function view(?User $user, User $model): bool
    {
        /*
         * users may always view themselves
         * moderators and admins may view any user
         */
        if ($user && ($user->is($model) || $this->manage($user))) {
            return true;
        }

        /*
         * regular users shouldn't be able to view banned users
         */
        if ($model->isBanned()) {
            throw new BannedUserException();
        }

        /*
         * TODO: check user's privacy settings
         */
        return true;
    }

    public function viewAchievementSetClaims(?User $user, User $model): bool
    {
        return true;
    }

    public function viewAwards(?User $user, User $model): bool
    {
        return true;
    }

    public function viewFollowers(?User $user, User $model): bool
    {
        // users can only view their own follower lists
        return $user?->is($model) ?? false;
    }

    public function viewFollowing(?User $user, User $model): bool
    {
        // users can only view their own following lists
        return $user?->is($model) ?? false;
    }

    public function viewLeaderboardEntries(?User $user, User $model): bool
    {
        return true;
    }

    public function viewPlayerAchievements(?User $user, User $model): bool
    {
        return true;
    }

    public function viewPlayerAchievementSets(?User $user, User $model): bool
    {
        return true;
    }

    public function viewPlayerGames(?User $user, User $model): bool
    {
        return true;
    }

    public function viewTickets(?User $user, User $model): bool
    {
        return $user !== null;
    }

    public function viewUserGameListEntries(?User $user, User $model): bool
    {
        // row-level per-kind visibility happens inside UserGameListEntrySchema::relatableQuery
        return $user !== null;
    }

    public function viewWallComments(?User $user, User $model): bool
    {
        // This is only to facilitate the V2 Web API.
        // Disabled or banned walls are hidden by the V2 controller hooks so both
        // related-resource and relationship-linkage routes return JSON:API 404s.
        return true;
    }

    public function create(User $user): bool
    {
        // nobody creates users just like that.
        return false;
    }

    public function update(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return true;
        }

        /*
         * Note: this is not related to implicit authorization for user settings but for moderation purposes
         */
        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function restore(User $user, User $model): bool
    {
        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function forceDelete(User $user, User $model): bool
    {
        // nobody, yet
        return false;
    }

    public function updateRoles(User $user, User $model): bool
    {
        // admins may update roles of non-root admins
        if (
            $user->hasRole(Role::ADMINISTRATOR)
            && !$model->hasAnyRole(Role::ROOT)
        ) {
            return true;
        }

        // code reviewers may not change their own developer role
        if ($model->is($user) && $this->isOnlyCodeReviewer($user)) {
            return false;
        }

        // users may attach any role to themselves
        if ($model->is($user)) {
            return true;
        }

        if ($this->canManageDeveloperRolesOf($user, $model)) {
            return true;
        }

        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function attachRole(User $user, User $model, SpatieRole $role): bool
    {
        if (
            !$this->requireAdministrativePrivileges($user, $model)
            && !$this->canManageDeveloperRolesOf($user, $model)
        ) {
            return false;
        }

        return $user->assignableRoles->contains($role->name);
    }

    public function detachRole(User $user, User $model, SpatieRole $role): bool
    {
        // code reviewers may not remove their own developer role
        if (
            $model->is($user)
            && $this->isOnlyCodeReviewer($user)
            && in_array($role->name, [Role::DEVELOPER, Role::DEVELOPER_JUNIOR], true)
        ) {
            return false;
        }

        // users may detach any role from themselves
        if ($model->is($user)) {
            return true;
        }

        // admins may update roles of non-root admins
        if (
            $user->hasRole(Role::ADMINISTRATOR)
            && !$model->hasAnyRole(Role::ROOT)
        ) {
            return $user->assignableRoles->contains($role->name);
        }

        if (
            !$this->requireAdministrativePrivileges($user, $model)
            && !$this->canManageDeveloperRolesOf($user, $model)
        ) {
            return false;
        }

        // make sure only roles are detachable that the request user is allowed to
        return $user->assignableRoles->contains($role->name);
    }

    public function ban(User $user, User $mode): bool
    {
        return $user->banned_at === null;
    }

    public function unban(User $user, User $mode): bool
    {
        return $user->banned_at !== null;
    }

    public function mute(User $user, User $mode): bool
    {
        return $user->muted_until === null;
    }

    public function unmute(User $user, User $mode): bool
    {
        return $user->muted_until !== null;
    }

    public function track(User $user, User $mode): bool
    {
        return $user->unranked_at !== null;
    }

    public function unrank(User $user, User $mode): bool
    {
        return $user->unranked_at === null;
    }

    public function resetEntireAccount(User $user, User $model): bool
    {
        // Admins and moderators can reset any account.
        if ($this->requireAdministrativePrivileges($user, $model)) {
            return true;
        }

        // Users can only reset their own account.
        if (!$user->is($model)) {
            return false;
        }

        // User must be unranked to reset their entire account.
        if ($user->unranked_at === null) {
            return false;
        }

        // Active developers cannot reset their entire account.
        if ($user->hasAnyRole([Role::DEVELOPER, Role::DEVELOPER_JUNIOR])) {
            return false;
        }

        return true;
    }

    public function viewFriends(User $user, User $model): bool
    {
        if (!$user->is($model)) {
            return false;
        }

        /*
         * TODO: check privacy settings
         */

        return true;
    }

    public function updateProfileSettings(User $user, User $model): bool
    {
        /*
         * users may only edit their own settings
         * kept here for settings button on profiles
         */
        if (!$user->is($model)) {
            return false;
        }

        return true;
    }

    public function updateAvatar(User $user): bool
    {
        // Users may only upload a new avatar if they have been a member for at
        // least 14 days or if they have earned at least a minimum number of points
        // in either mode.

        if ($user->isMuted()) {
            return false;
        }

        if ($user->points_hardcore >= Rank::MIN_POINTS || $user->points >= Rank::MIN_POINTS) {
            return true;
        }

        $membershipDuration = Carbon::now()->diffInDays($user->created_at ?? Carbon::now(), true);
        if ($membershipDuration >= 14) {
            return true;
        }

        return false;
    }

    public function deleteAvatar(User $user, User $model): bool
    {
        // users may delete their own avatar
        if ($user->is($model)) {
            return true;
        }

        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function updateMotto(User $user, User $model): bool
    {
        // users may update their own motto
        if ($user->is($model) && $user->isEmailVerified()) {
            return true;
        }

        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function deleteMotto(User $user, User $model): bool
    {
        // users may delete their own motto
        if ($user->is($model)) {
            return true;
        }

        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function manipulateApiKeys(User $user, User $model): bool
    {
        // users may manipulate their own web and connect api keys
        if ($user->is($model) && $user->isEmailVerified()) {
            return true;
        }

        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function clearUserWall(User $user, User $model): bool
    {
        // users can clear their own profile walls
        if ($user->is($model)) {
            return true;
        }

        return $this->requireAdministrativePrivileges($user, $model);
    }

    public function createModerationReports(User $user): bool
    {
        // Unverified users and muted users cannot create reports.
        if (!$user->isEmailVerified() || $user->isMuted()) {
            return false;
        }

        // Fresh accounts cannot create reports.
        if ($user->isFreshAccount()) {
            return false;
        }

        return true;
    }

    public function viewDeveloperFeed(User $user, User $model): bool
    {
        if ($user->yield_unlocks === 0) {
            return false;
        }

        // If the target user is blocking you, you can't view their feed.
        if ($model->isBlocking($user)) {
            return false;
        }

        return true;
    }

    public function viewDisplayNameHistory(User $user, User $model): bool
    {
        if ($model->isBlocking($user)) {
            return false;
        }

        return $user->hasAnyRole([
            Role::ADMINISTRATOR,
            Role::MODERATOR,
            Role::DEV_COMPLIANCE,
            Role::QUALITY_ASSURANCE,
            Role::EVENT_MANAGER,
            Role::GAME_EDITOR,
            Role::CHEAT_INVESTIGATOR,
        ]);
    }

    /**
     * Code reviewers may only touch the developer roles of regular team members.
     * Changing someone's developer role also strips their staff developer roles
     * (code reviewer, QA, dev compliance), so other staff and admins are off-limits.
     */
    private function canManageDeveloperRolesOf(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return false;
        }

        if (!$this->manageDeveloperRoles($user)) {
            return false;
        }

        return !$model->hasAnyRole([
            Role::ROOT,
            Role::ADMINISTRATOR,
            Role::MODERATOR,
            Role::CODE_REVIEWER,
            Role::QUALITY_ASSURANCE,
            Role::DEV_COMPLIANCE,
        ]);
    }

    private function isOnlyCodeReviewer(User $user): bool
    {
        return $this->manageDeveloperRoles($user) && !$this->requireAdministrativePrivileges($user);
    }

    private function requireAdministrativePrivileges(User $user, ?User $model = null): bool
    {
        if (!$model) {
            return $user->hasAnyRole([
                Role::ROOT,
                Role::ADMINISTRATOR,
                Role::MODERATOR,
            ]);
        }

        /*
         * users may not manage themselves
         */
        if ($user->is($model)) {
            return false;
        }

        /*
         * root may not manage other root
         */
        if ($user->hasRole(Role::ROOT)) {
            if ($model->hasAnyRole(Role::ROOT)) {
                return false;
            }

            return true;
        }

        /*
         * admins may not manage other admins
         */
        if ($user->hasRole(Role::ADMINISTRATOR)) {
            if ($model->hasAnyRole(Role::ROOT, Role::ADMINISTRATOR)) {
                return false;
            }
        }

        /*
         * moderators may not delete root, admins, or other moderators
         */
        if ($user->hasRole(Role::MODERATOR)) {
            if ($model->hasAnyRole([Role::ROOT, Role::ADMINISTRATOR, Role::MODERATOR])) {
                return false;
            }
        }

        return $user->hasAnyRole([
            Role::ROOT,
            Role::ADMINISTRATOR,
            Role::MODERATOR,
        ]);
    }
}
