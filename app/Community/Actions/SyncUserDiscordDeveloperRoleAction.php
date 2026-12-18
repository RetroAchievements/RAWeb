<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Models\User;

/**
 * Mirror a user's site developer role (developer / junior developer) onto the
 * main Discord server, so whoever changes it on the site doesn't also need to
 * ask a moderator to update Discord.
 *
 * Discord role IDs come from services.discord.developer_roles. Any role that
 * isn't configured is skipped, and the whole action is a no-op when the bot
 * isn't configured (eg: local development).
 */
class SyncUserDiscordDeveloperRoleAction
{
    /**
     * @param User $user the user whose developer role changed
     * @param string|null $developerRoleAfter Role::DEVELOPER, Role::DEVELOPER_JUNIOR, or null if they're no longer a developer
     */
    public function execute(User $user, ?string $developerRoleAfter): void
    {
        /** @var array<string, string> $discordRoleIds keyed by site role name, eg: Role::DEVELOPER */
        $discordRoleIds = array_filter(
            (array) config('services.discord.developer_roles', []),
            fn ($id) => !empty($id),
        );

        if (empty($discordRoleIds)) {
            return;
        }

        $roleIdToAdd = $developerRoleAfter !== null ? ($discordRoleIds[$developerRoleAfter] ?? null) : null;

        // A user can only hold a single developer role at a time.
        $roleIdsToRemove = array_values(array_filter(
            $discordRoleIds,
            fn (string $id, string $roleName) => $roleName !== $developerRoleAfter,
            ARRAY_FILTER_USE_BOTH,
        ));

        // Careful: RemoveUserDiscordRolesAction removes *every* role when given an empty array.
        if (!empty($roleIdsToRemove)) {
            (new RemoveUserDiscordRolesAction())->execute($user, $roleIdsToRemove);
        }

        if ($roleIdToAdd !== null) {
            (new AddUserDiscordRolesAction())->execute($user, [$roleIdToAdd]);
        }
    }
}
