<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Models\User;

class SyncUserDiscordDeveloperRoleAction
{
    public function execute(User $user, ?string $developerRole): void
    {
        /** @var array<string, string> $discordRoleIds */
        $discordRoleIds = array_filter(
            (array) config('services.discord.developer_roles', []),
            fn ($id) => !empty($id),
        );

        if (empty($discordRoleIds)) {
            return;
        }

        $roleIdToAdd = $developerRole !== null ? ($discordRoleIds[$developerRole] ?? null) : null;

        $roleIdsToRemove = array_values(array_filter(
            $discordRoleIds,
            fn (string $id, string $roleName) => $roleName !== $developerRole,
            ARRAY_FILTER_USE_BOTH,
        ));

        // An empty array would remove *every* role.
        if (!empty($roleIdsToRemove)) {
            app(RemoveUserDiscordRolesAction::class)->execute($user, $roleIdsToRemove);
        }

        // Mute and ban remove all Discord roles on purpose, so don't give one back.
        if ($roleIdToAdd !== null && !$user->isMuted() && !$user->isBanned()) {
            app(AddUserDiscordRolesAction::class)->execute($user, [$roleIdToAdd]);
        }
    }
}
