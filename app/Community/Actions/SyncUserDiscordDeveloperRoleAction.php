<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Models\User;

/**
 * Mirrors a user's developer role onto Discord. No-op when the role IDs aren't configured.
 */
class SyncUserDiscordDeveloperRoleAction
{
    /**
     * @param string|null $developerRoleAfter null when the user is no longer a developer
     */
    public function execute(User $user, ?string $developerRoleAfter): void
    {
        /** @var array<string, string> $discordRoleIds */
        $discordRoleIds = array_filter(
            (array) config('services.discord.developer_roles', []),
            fn ($id) => !empty($id),
        );

        if (empty($discordRoleIds)) {
            return;
        }

        $roleIdToAdd = $developerRoleAfter !== null ? ($discordRoleIds[$developerRoleAfter] ?? null) : null;

        $roleIdsToRemove = array_values(array_filter(
            $discordRoleIds,
            fn (string $id, string $roleName) => $roleName !== $developerRoleAfter,
            ARRAY_FILTER_USE_BOTH,
        ));

        // An empty array would remove *every* role.
        if (!empty($roleIdsToRemove)) {
            (new RemoveUserDiscordRolesAction())->execute($user, $roleIdsToRemove);
        }

        if ($roleIdToAdd !== null) {
            (new AddUserDiscordRolesAction())->execute($user, [$roleIdToAdd]);
        }
    }
}
