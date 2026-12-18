<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Game;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class GamePolicy
{
    use HandlesAuthorization;

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::GAME_EDITOR,

            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,

            Role::ARTIST,
            Role::MEDIA_EDITOR,
            Role::WRITER,

            Role::EVENT_MANAGER,
            Role::PLAYTEST_MANAGER,

            Role::MANUAL_UNLOCKER,
            Role::CHEAT_INVESTIGATOR,
        ]);
    }

    public function manageContributionCredit(User $user, Game $game): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::ARTIST,
            Role::PLAYTEST_MANAGER,
        ]);
    }

    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Game $game): bool
    {
        return true;
    }

    public function viewContributionCredit(User $user, Game $game): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::GAME_EDITOR,

            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,

            Role::ARTIST,
            Role::EVENT_MANAGER,
            Role::PLAYTEST_MANAGER,
        ]);
    }

    public function viewDetails(User $user, ?Game $game = null): bool
    {
        return $user->hasAnyRole([
            Role::ROOT,
            Role::ADMINISTRATOR,
            Role::MODERATOR,
            Role::GAME_HASH_MANAGER,
            Role::GAME_EDITOR,

            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,

            Role::ARTIST,
            Role::WRITER,

            Role::EVENT_MANAGER,
            Role::RELEASE_MANAGER,
        ]);
    }

    public function viewDeveloperInterest(User $user, Game $game): bool
    {
        $hasActivePrimaryClaim = $user->achievementSetClaims()
            ->whereGameId($game->id)
            ->primaryClaim()
            ->activeOrInReview()
            ->exists();

        // Devs and JrDevs can see the page, but they need to have an
        // active primary claim first. Collaborators for the game
        // cannot open the page.
        if ($hasActivePrimaryClaim) {
            return true;
        }

        // Mods and admins can see everything.
        return $user->hasAnyRole([
            Role::ADMINISTRATOR,
            Role::MODERATOR,
        ]);
    }

    public function viewModifications(User $user): bool
    {
        return $this->manage($user);
    }

    public function viewAchievementSetClaims(?User $user, Game $game): bool
    {
        return true;
    }

    public function viewComments(?User $user, Game $game): bool
    {
        return true;
    }

    public function viewHashes(?User $user, Game $game): bool
    {
        return true;
    }

    public function viewTickets(?User $user, Game $game): bool
    {
        return $user !== null;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::DEVELOPER,
        ]);
    }

    public function createFromFilament(User $user): bool
    {
        return $user->hasAnyRole([
            Role::ADMINISTRATOR,
            Role::GAME_HASH_MANAGER,
            Role::GAME_EDITOR,
        ]);
    }

    public function createForumTopic(User $user, Game $game): bool
    {
        if ($game->forum_topic_id) {
            return false;
        }

        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::FORUM_MANAGER,
            Role::MODERATOR,
        ]);
    }

    public function update(User $user, Game $game): bool
    {
        $canAlwaysUpdate = $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::GAME_EDITOR,
            Role::DEVELOPER,
            Role::ARTIST,
            Role::MEDIA_EDITOR,
        ]);

        if ($canAlwaysUpdate) {
            return true;
        }

        // If the user has a DEVELOPER_JUNIOR role, they need to have a claim
        // on the game or be the sole author of its achievements to be able to
        // update any of its metadata.
        if ($user->hasRole(Role::DEVELOPER_JUNIOR)) {
            return $this->canDeveloperJuniorUpdateGame($user, $game);
        }

        return false;
    }

    public function delete(User $user, Game $game): bool
    {
        return false;
    }

    public function restore(User $user, Game $game): bool
    {
        return false;
    }

    public function forceDelete(User $user, Game $game): bool
    {
        return false;
    }

    public function updateField(User $user, Game $game, string $fieldName): bool
    {
        if ($fieldName === 'is_ticket_quarantine_enabled') {
            return $user->hasRole(Role::ADMINISTRATOR);
        }

        $roleFieldPermissions = [
            // Junior Developers cannot edit the game title.
            Role::DEVELOPER_JUNIOR => [
                'banner',
                'legacy_guide_url',
                'developer',
                'publisher',
                'genre',
                'image_icon_asset_path',
                'image_box_art_asset_path',
                'image_title_asset_path',
                'image_ingame_asset_path',
                'screenshots',
                'released_at',
                'released_at_granularity',
                'trigger_definition',
            ],

            Role::DEVELOPER => [
                'banner',
                'title',
                'legacy_guide_url',
                'developer',
                'publisher',
                'genre',
                'image_icon_asset_path',
                'image_box_art_asset_path',
                'image_title_asset_path',
                'image_ingame_asset_path',
                'screenshots',
                'released_at',
                'released_at_granularity',
                'trigger_definition',
            ],

            Role::GAME_EDITOR => [
                'screenshots',
            ],

            Role::MEDIA_EDITOR => [
                'screenshots',
            ],

            Role::ARTIST => [
                'banner',
                'image_icon_asset_path',
            ],
        ];

        // Some roles can edit everything.
        if ($user->hasAnyRole([Role::ROOT, Role::GAME_HASH_MANAGER, Role::MODERATOR])) {
            return true;
        }

        $userRoles = $user->getRoleNames();

        // Aggregate the allowed fields for all roles the user has.
        $allowedFieldsForUser = collect($roleFieldPermissions)
            ->filter(function ($fields, $role) use ($userRoles, $user, $game) {
                if (!$userRoles->contains($role)) {
                    return false;
                }

                // Junior Developers have additional specific criteria that must be satisfied
                // before they are allowed to edit game fields.
                if ($role === Role::DEVELOPER_JUNIOR) {
                    return $this->canDeveloperJuniorUpdateGame($user, $game);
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

    public function clearScreenshots(User $user, Game $game): bool
    {
        return $user->hasAnyRole([
            Role::ADMINISTRATOR,
            Role::GAME_EDITOR,
            Role::MEDIA_EDITOR,
        ]);
    }

    public static function canDeveloperJuniorUpdateGame(User $user, Game $game): bool
    {
        // If the user has a DEVELOPER_JUNIOR role, they need to have a claim
        // on the game or be the sole author of its achievements to be able to
        // update any of the game's metadata.

        if ($user->hasActiveClaimOnGameId($game->id)) {
            return true;
        }

        $game->loadMissing('achievements.developer');

        $hasAchievements = $game->achievements->isNotEmpty();

        return $hasAchievements && $game->achievements->every(function ($achievement) use ($user) {
            return $achievement->developer->is($user);
        });
    }
}
