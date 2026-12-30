<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\UserDeleted;
use App\Listeners\SendUserRegistrationNotification;
use App\Models\AchievementComment;
use App\Models\Comment;
use App\Models\Event;
use App\Models\EventAchievement;
use App\Models\ForumTopicComment;
use App\Models\Game;
use App\Models\GameAchievementSet;
use App\Models\GameComment;
use App\Models\GameSet;
use App\Models\GameSetLink;
use App\Models\LeaderboardEntry;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\UserComment;
use App\Models\UserRelation;
use App\Observers\CommentObserver;
use App\Observers\EventAchievementObserver;
use App\Observers\EventObserver;
use App\Observers\ForumTopicCommentObserver;
use App\Observers\GameAchievementSetObserver;
use App\Observers\GameObserver;
use App\Observers\GameSetLinkObserver;
use App\Observers\GameSetObserver;
use App\Observers\LeaderboardEntryObserver;
use App\Observers\TicketObserver;
use App\Observers\UserObserver;
use App\Observers\UserRelationObserver;
use App\Platform\Events\SiteBadgeAwarded;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        /*
         * framework
         */
        // Registered::class => [
        //     'App\Listeners\LogRegisteredUser',
        // ],
        // Attempting::class => [
        //     'App\Listeners\LogAuthenticationAttempt',
        // ],
        // Authenticated::class => [
        //     'App\Listeners\LogAuthenticated',
        // ],
        Login::class => [
            // UpdateUserTimezone::class,
        ],
        // Failed::class => [
        //     'App\Listeners\LogFailedLogin',
        // ],
        // Logout::class => [
        //     'App\Listeners\LogSuccessfulLogout',
        // ],
        // Lockout::class => [
        //     'App\Listeners\LogLockout',
        // ],
        // PasswordReset::class => [
        //     'App\Listeners\LogPasswordReset',
        // ],
        Registered::class => [
            // TODO SendEmailVerificationNotification::class,
            SendUserRegistrationNotification::class,
        ],
        SiteBadgeAwarded::class => [
            // TODO Notify user
        ],
        UserDeleted::class => [
            // TODO Notify user/moderation
        ],
        Verified::class => [
            // UserVerifiedEmail::class,
        ],
    ];

    public function boot(): void
    {
        User::observe(UserObserver::class);
        UserRelation::observe(UserRelationObserver::class);

        foreach ([Comment::class, AchievementComment::class, GameComment::class, TicketComment::class, UserComment::class] as $commentClass) {
            $commentClass::observe(CommentObserver::class);
        }
        ForumTopicComment::observe(ForumTopicCommentObserver::class);

        Event::observe(EventObserver::class);
        EventAchievement::observe(EventAchievementObserver::class);

        Game::observe(GameObserver::class);
        GameAchievementSet::observe(GameAchievementSetObserver::class);
        GameSetLink::observe(GameSetLinkObserver::class);
        GameSet::observe(GameSetObserver::class);

        LeaderboardEntry::observe(LeaderboardEntryObserver::class);

        Ticket::observe(TicketObserver::class);
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
