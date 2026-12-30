<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Enums\Permissions;
use App\Models\Role;
use App\Models\User;

class GrantDeveloperRoleAction
{
    public function execute(User $user, string $developerRole, User $actingUser): void
    {
        // The role may already be attached, as on the Roles page.
        // assignRole() skips only roles in the loaded relation, and a stale relation would insert a duplicate row.
        $user->load('roles');

        $otherDeveloperRole = $developerRole === Role::DEVELOPER ? Role::DEVELOPER_JUNIOR : Role::DEVELOPER;
        $priorDeveloperRole = $user->hasRole($otherDeveloperRole) ? $otherDeveloperRole : null;

        if ($priorDeveloperRole !== null) {
            $user->removeRole($priorDeveloperRole);
        }

        // Junior developers cannot hold staff roles.
        if ($developerRole === Role::DEVELOPER_JUNIOR) {
            foreach (Role::developerStaffRoles() as $staffRole) {
                if ($user->hasRole($staffRole)) {
                    $user->removeRole($staffRole);
                }
            }
        }

        $user->assignRole($developerRole);

        // Moderators keep their moderation power.
        // A negative value is a legacy ban, and a developer value would let the user log in again.
        $currentPermissions = (int) $user->getAttribute('Permissions');
        if ($currentPermissions >= Permissions::Unregistered && $currentPermissions < Permissions::Moderator) {
            $user->setAttribute(
                'Permissions',
                $developerRole === Role::DEVELOPER ? Permissions::Developer : Permissions::JuniorDeveloper,
            );
            $user->saveQuietly();
        }

        (new ProcessDeveloperRoleChangeAction())->execute($user, $priorDeveloperRole, $developerRole, $actingUser);
    }
}
