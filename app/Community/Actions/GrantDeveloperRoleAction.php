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
        $priorDeveloperRole = $user->hasRole(Role::DEVELOPER_JUNIOR) ? Role::DEVELOPER_JUNIOR : null;

        if ($priorDeveloperRole !== null) {
            $user->removeRole($priorDeveloperRole);
        }
        $user->assignRole($developerRole);

        // Don't take moderation power away from a moderator.
        if ((int) $user->getAttribute('Permissions') < Permissions::Moderator) {
            $user->setAttribute(
                'Permissions',
                $developerRole === Role::DEVELOPER ? Permissions::Developer : Permissions::JuniorDeveloper,
            );
            $user->saveQuietly();
        }

        (new ProcessDeveloperRoleChangeAction())->execute($user, $priorDeveloperRole, $developerRole, $actingUser);

        app(SyncUserDiscordDeveloperRoleAction::class)->execute($user, $developerRole);
    }
}
