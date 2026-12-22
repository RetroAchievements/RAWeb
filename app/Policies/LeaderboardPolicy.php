<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Game;
use App\Models\Leaderboard;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class LeaderboardPolicy
{
    use HandlesAuthorization;

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
            Role::EVENT_MANAGER,
            Role::CHEAT_INVESTIGATOR,

            /*
             * writers may update leaderboard titles and descriptions
             */
            Role::WRITER,
        ]);
    }

    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Leaderboard $leaderboard): bool
    {
        return true;
    }

    public function viewEntries(?User $user, Leaderboard $leaderboard): bool
    {
        return true;
    }

    public function create(User $user, ?Game $game = null): bool
    {
        if ($game && $user->hasRole(Role::DEVELOPER_JUNIOR)) {
            return $user->hasActiveClaimOnGameId($game->id);
        }

        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::EVENT_MANAGER,
        ]);
    }

    public function update(User $user, Leaderboard $leaderboard): bool
    {
        $canEditAnyLeaderboard = $user->hasAnyRole([
            /*
             * developers can upload/edit any leaderboard
             */
            Role::DEVELOPER,

            /*
             * writers may update leaderboard title and description if the respective leaderboard are open for editing
             */
            Role::WRITER,

            /*
             * event managers may update title, description, state and display order to facilitate leaderboards for events
             */
            Role::EVENT_MANAGER,
        ]);

        if ($canEditAnyLeaderboard) {
            return true;
        }

        // Junior Developers have additional specific criteria that must be satisfied
        // before they are allowed to edit leaderboard fields.
        if ($user->hasRole(Role::DEVELOPER_JUNIOR)) {
            return $this->juniorDeveloperCanUpdate($user, $leaderboard);
        }

        return false;
    }

    public function updateField(User $user, ?Leaderboard $leaderboard, string $fieldName): bool
    {
        $roleFieldPermissions = [
            Role::DEVELOPER_JUNIOR => ['title', 'description', 'format', 'rank_asc', 'order_column', 'trigger_definition'],
            Role::DEVELOPER => ['title', 'description', 'format', 'rank_asc', 'order_column', 'state', 'trigger_definition'],
            Role::WRITER => ['title', 'description'],
            Role::EVENT_MANAGER => ['title', 'description', 'order_column', 'state'],
        ];

        // Root can edit everything.
        if ($user->hasRole(Role::ROOT)) {
            return true;
        }

        // if order_column is less than 0, a claim is required to change its value
        if ($fieldName === 'order_column' && $leaderboard?->order_column < 0) {
            return $user->hasActiveClaimOnGameId($leaderboard->game_id);
        }

        $userRoles = $user->getRoleNames();

        // Aggregate the allowed fields for all roles the user has.
        $allowedFieldsForUser = collect($roleFieldPermissions)
            ->filter(function ($fields, $role) use ($userRoles, $user, $leaderboard) {
                if (!$userRoles->contains($role)) {
                    return false;
                }

                // Junior Developers have additional specific criteria that must be satisfied
                // before they are allowed to edit leaderboard fields.
                if ($role === Role::DEVELOPER_JUNIOR) {
                    return isset($leaderboard) && $this->juniorDeveloperCanUpdate($user, $leaderboard);
                }

                return true;
            })
            ->collapse()
            ->unique()
            ->all();

        // If any of the user's roles allow updating the specified field, return true.
        // Otherwise, they can't edit the field.
        return in_array($fieldName, $allowedFieldsForUser, true);
    }

    private function juniorDeveloperCanUpdate(User $user, Leaderboard $leaderboard): bool
    {
        // If the user has a DEVELOPER_JUNIOR role, they need to be the leaderboard author,
        // have a claim on the game, and the leaderboard must not be promoted.

        // NOTE: we can't restrict changes to just unpromoted leaderboards until the DLL
        //       changes to support unpromoted leaderboards are available to users.
        return // $leaderboard->state === LeaderboardState::Unpromoted &&
            $leaderboard->author_id === $user->id
            && $user->hasActiveClaimOnGameId($leaderboard->game_id);
    }

    public function delete(User $user, Leaderboard $leaderboard): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
        ]);
    }

    public function restore(User $user, Leaderboard $leaderboard): bool
    {
        return false;
    }

    public function forceDelete(User $user, Leaderboard $leaderboard): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
        ]);
    }

    public function resetAllEntries(User $user): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
        ]);
    }

    public function clone(User $user): bool
    {
        return $user->hasAnyRole([
            Role::EVENT_MANAGER,
        ]);
    }

    public function merge(User $user, Leaderboard $leaderboard): bool
    {
        if ($this->mergeAny($user)) {
            return true;
        }

        // Developers can only merge leaderboards they authored.
        if ($user->hasRole(Role::DEVELOPER)) {
            return $leaderboard->author_id === $user->id;
        }

        return false;
    }

    public function mergeAny(User $user): bool
    {
        // QA and DevCompliance can merge any leaderboard.
        return $user->hasAnyRole([
            Role::QUALITY_ASSURANCE,
            Role::DEV_COMPLIANCE,
        ]);
    }
}
