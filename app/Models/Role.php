<?php

declare(strict_types=1);

namespace App\Models;

use Fico7489\Laravel\Pivot\Traits\PivotEventTrait;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('UserRole')]
class Role extends SpatieRole
{
    /*
     * Providers Traits
     */
    use PivotEventTrait;

    // roles

    public const ROOT = 'root';

    // admin roles assigned by root
    public const ADMINISTRATOR = 'administrator';
    public const RELEASE_MANAGER = 'release-manager';

    // creator roles assigned by admin
    public const GAME_HASH_MANAGER = 'game-hash-manager';
    public const DEV_COMPLIANCE = 'dev-compliance';
    public const QUALITY_ASSURANCE = 'quality-assurance';
    public const CODE_REVIEWER = 'code-reviewer';
    public const DEVELOPER = 'developer';
    public const DEVELOPER_JUNIOR = 'developer-junior';
    public const ARTIST = 'artist';
    public const WRITER = 'writer';
    public const GAME_EDITOR = 'game-editor';
    public const PLAY_TESTER = 'play-tester';

    // moderation roles assigned by admin
    public const MODERATOR = 'moderator';
    public const FORUM_MANAGER = 'forum-manager';
    public const TICKET_MANAGER = 'ticket-manager';
    public const MANUAL_UNLOCKER = 'manual-unlocker';
    public const NEWS_MANAGER = 'news-manager';
    public const EVENT_MANAGER = 'event-manager';
    public const PLAYTEST_MANAGER = 'playtest-manager';
    public const SET_DESIGNER = 'set-designer';
    public const MEDIA_EDITOR = 'media-editor';
    public const CHEAT_INVESTIGATOR = 'cheat-investigator';

    // vanity roles assigned by root
    public const FOUNDER = 'founder';
    public const ENGINEER = 'engineer';
    public const TEAM_ACCOUNT = 'team-account';

    // vanity roles assigned by admin
    public const COMMUNITY_MANAGER = 'community-manager'; // effectively a moderator
    public const SUPPORTER = 'supporter';

    /**
     * This is a method rather than a constant because every constant on
     * this class is reflected into the generated TypeScript UserRole map,
     * which can only hold scalars.
     *
     * @return string[]
     */
    public static function nonTeamRoles(): array
    {
        return [
            self::SUPPORTER,
        ];
    }

    /**
     * Only full developers may hold these roles. Junior devs may not.
     *
     * @return string[]
     */
    public static function developerStaffRoles(): array
    {
        return [
            self::QUALITY_ASSURANCE,
            self::DEV_COMPLIANCE,
            self::CODE_REVIEWER,
        ];
    }

    public static function toFilamentColor(string $role): string
    {
        return match ($role) {
            Role::ROOT => 'gray',

            // admin roles assigned by root
            Role::ADMINISTRATOR => 'danger',
            Role::RELEASE_MANAGER => 'warning',

            // creator roles assigned by admin
            Role::GAME_HASH_MANAGER => 'warning',
            Role::DEV_COMPLIANCE => 'success',
            Role::QUALITY_ASSURANCE => 'success',
            Role::CODE_REVIEWER => 'success',
            Role::DEVELOPER => 'success',
            Role::DEVELOPER_JUNIOR => 'success',
            Role::ARTIST => 'success',
            Role::WRITER => 'success',
            Role::GAME_EDITOR => 'success',
            Role::PLAY_TESTER => 'success',

            // moderation roles assigned by admin
            Role::MODERATOR => 'warning',
            Role::FORUM_MANAGER => 'info',
            Role::TICKET_MANAGER => 'info',
            Role::MANUAL_UNLOCKER => 'info',
            Role::NEWS_MANAGER => 'info',
            Role::EVENT_MANAGER => 'info',
            Role::PLAYTEST_MANAGER => 'info',
            Role::SET_DESIGNER => 'info',
            Role::MEDIA_EDITOR => 'info',
            Role::CHEAT_INVESTIGATOR => 'info',

            // vanity roles assigned by root
            Role::FOUNDER => 'primary',
            Role::ENGINEER => 'primary',
            Role::TEAM_ACCOUNT => 'primary',

            // vanity roles assigned by admin
            Role::COMMUNITY_MANAGER => 'info', // effectively a moderator
            Role::SUPPORTER => 'info',

            default => 'gray',
        };
    }

    public static function boot()
    {
        parent::boot();

        // record users role attach/detach in audit log

        static::pivotAttached(function ($model, $relationName, $pivotIds, $pivotIdsAttributes) {
            if ($relationName === 'users') {
                foreach ($pivotIds as $pivotId) {
                    $user = User::find($pivotId);
                    activity()->causedBy(Auth::user())->performedOn($user)
                        ->withProperty('relationships', ['roles' => [$model->id]])
                        ->withProperty('attributes', ['roles' => [$model->id => []]])
                        ->event('pivotAttached')
                        ->log('pivotAttached');
                }
            }
        });

        static::pivotDetached(function ($model, $relationName, $pivotIds) {
            if ($relationName === 'users') {
                foreach ($pivotIds as $pivotId) {
                    $user = User::find($pivotId);
                    activity()->causedBy(Auth::user())->performedOn($user)
                        ->withProperty('relationships', ['roles' => [$model->id]])
                        ->event('pivotDetached')
                        ->log('pivotDetached');
                }
            }
        });
    }

    public function getTitleAttribute(): string
    {
        return __('permission.role.' . $this->name);
    }
}
