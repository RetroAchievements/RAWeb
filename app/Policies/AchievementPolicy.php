<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Achievement;
use App\Models\EventAchievement;
use App\Models\Role;
use App\Models\System;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AchievementPolicy
{
    use HandlesAuthorization;

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([
            /*
             * game hash manager may delete or restore achievements
             */
            Role::GAME_HASH_MANAGER,

            /*
             * developers may at least upload new achievements to the server, create code notes, etc
             */
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,

            /*
             * moderators may remove unfit content from achievements
             */
            Role::MODERATOR,

            /*
             * artists may update achievement badges if the respective achievements are open for editing
             */
            Role::ARTIST,

            /*
             * writers may update achievement title and description if the respective achievements are open for editing
             */
            Role::WRITER,

            /*
             * unlockers can view achievement logic as part of their review
             */
            Role::MANUAL_UNLOCKER,
        ]);
    }

    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Achievement $achievement): bool
    {
        return true;
    }

    public function viewComments(?User $user, Achievement $achievement): bool
    {
        return true;
    }

    public function viewPlayerAchievements(?User $user, Achievement $achievement): bool
    {
        return true;
    }

    public function viewLogic(User $user, Achievement $achievement): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
            Role::MANUAL_UNLOCKER,
            Role::WRITER,
        ]);
    }

    public function viewTickets(?User $user, Achievement $achievement): bool
    {
        return $user !== null;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
        ]);
    }

    /**
     * Whether the user can update any standard achievement without per-record checks.
     * Junior developers and event achievements need per-record checks via update().
     */
    public function updateAny(User $user): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::ARTIST,
            Role::WRITER,
        ]);
    }

    public function update(User $user, Achievement $achievement): bool
    {
        if ($this->isEventAchievement($achievement)) {
            return $user->can('update', EventAchievement::class);
        }

        if ($this->updateAny($user)) {
            return true;
        }

        // Junior Developers have additional specific criteria that must be satisfied
        // before they are allowed to edit achievement fields.
        if ($user->hasRole(Role::DEVELOPER_JUNIOR)) {
            return $this->juniorDeveloperCanUpdate($user, $achievement);
        }

        return false;
    }

    private function juniorDeveloperCanUpdate(User $user, Achievement $achievement): bool
    {
        // If the user has a DEVELOPER_JUNIOR role, they need to be the achievement author,
        // have a claim on the game, and the achievement must not be promoted.
        return !$achievement->is_promoted && $achievement->user_id === $user->id
            && $user->hasActiveClaimOnGameId($achievement->game->id);
    }

    /**
     * Event achievements mirror a source achievement and are managed by event managers.
     */
    private function isEventAchievement(Achievement $achievement): bool
    {
        return $achievement->game?->system_id === System::Events;
    }

    public function delete(User $user, Achievement $achievement): bool
    {
        if ($achievement->is_promoted || $achievement->unlocks_total) {
            return false;
        }

        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::DEVELOPER,
        ]);
    }

    public function restore(User $user, Achievement $achievement): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::DEVELOPER,
        ]);
    }

    public function forceDelete(User $user, Achievement $achievement): bool
    {
        // TODO allow GAME_HASH_MANAGER to force delete any achievement
        return false;
    }

    public function updateField(User $user, ?Achievement $achievement, string $fieldName): bool
    {
        $roleFieldPermissions = [
            Role::DEVELOPER_JUNIOR => ['title', 'description', 'type', 'points', 'order_column', 'image_name'],
            Role::DEVELOPER => ['title', 'description', 'is_promoted', 'type', 'points', 'order_column', 'embed_url', 'image_name'],
            Role::WRITER => ['title', 'description'],
            Role::ARTIST => ['image_name'],
        ];

        // Root can edit everything.
        if ($user->hasRole(Role::ROOT)) {
            return true;
        }

        if (isset($achievement) && $this->isEventAchievement($achievement)) {
            return $user->can('update', EventAchievement::class);
        }

        $userRoles = $user->getRoleNames();

        // Aggregate the allowed fields for all roles the user has.
        $allowedFieldsForUser = collect($roleFieldPermissions)
            ->filter(function ($fields, $role) use ($userRoles, $user, $achievement) {
                if (!$userRoles->contains($role)) {
                    return false;
                }

                // Junior Developers have additional specific criteria that must be satisfied
                // before they are allowed to edit achievement fields.
                if ($role === Role::DEVELOPER_JUNIOR) {
                    return isset($achievement) && $this->juniorDeveloperCanUpdate($user, $achievement);
                }

                return true;
            })
            ->collapse()
            ->unique()
            ->all();

        // If any of the user's roles allow updating the specified field, return true.
        // Otherwise, they can't edit the field.
        if (in_array($fieldName, $allowedFieldsForUser, true)) {
            return true;
        }

        return false;
    }

    public function quickEdit(User $user, ?Achievement $achievement): bool
    {
        $fields = ['title', 'description', 'type', 'points', 'is_promoted'];

        foreach ($fields as $field) {
            if ($this->updateField($user, $achievement, $field)) {
                return true;
            }
        }

        return false;
    }

    public function viewModifications(User $user): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
            Role::MODERATOR,
            Role::ARTIST,
            Role::WRITER,
        ]);
    }

    public function viewContributionCredit(User $user, Achievement $achievement): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
            Role::MODERATOR,
            Role::ARTIST,
            Role::WRITER,
        ]);
    }

    public function assignMaintainer(User $user): bool
    {
        return $user->hasAnyRole([
            Role::ADMINISTRATOR,
            Role::QUALITY_ASSURANCE,
        ]);
    }
}
