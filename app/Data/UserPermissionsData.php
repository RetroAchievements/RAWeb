<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Achievement;
use App\Models\AchievementSetClaim;
use App\Models\ForumTopic;
use App\Models\Game;
use App\Models\GameSet;
use App\Models\Leaderboard;
use App\Models\OAuthClient;
use App\Models\PlayerAchievement;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Policies\AchievementCommentPolicy;
use App\Policies\GameCommentPolicy;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('UserPermissions')]
class UserPermissionsData extends Data
{
    public function __construct(
        public Lazy|bool $authorizeForumTopicComments,
        public Lazy|bool $claimTicket,
        public Lazy|bool $createAchievementComments,
        public Lazy|bool $createAchievementSetClaims,
        public Lazy|bool $createForumTopicComments,
        public Lazy|bool $createGameComments,
        public Lazy|bool $createGameForumTopic,
        public Lazy|bool $createGameScreenshot,
        public Lazy|bool $createMessageThreads,
        public Lazy|bool $createModerationReports,
        public Lazy|bool $createOAuthClients,
        public Lazy|bool $createTicket,
        public Lazy|bool $createTicketAttachments,
        public Lazy|bool $createTicketComments,
        public Lazy|bool $createUserBetaFeedbackSubmission,
        public Lazy|bool $createUsernameChangeRequest,
        public Lazy|bool $deleteForumTopic,
        public Lazy|bool $develop,
        public Lazy|bool $lockForumTopic,
        public Lazy|bool $manageAchievements,
        public Lazy|bool $manageAchievementSetClaims,
        public Lazy|bool $manageEmulators,
        public Lazy|bool $manageEvents,
        public Lazy|bool $manageForumTopicComments,
        public Lazy|bool $manageForumTopics,
        public Lazy|bool $manageGameHashes,
        public Lazy|bool $manageGames,
        public Lazy|bool $manageGameSets,
        public Lazy|bool $manipulateApiKeys,
        public Lazy|bool $manuallyAwardAchievements,
        public Lazy|bool $quickEditAchievement,
        public Lazy|bool $releaseTicketClaim,
        public Lazy|bool $resetEntireAccount,
        public Lazy|bool $reviewAchievementSetClaims,
        public Lazy|bool $updateAchievementDescription,
        public Lazy|bool $updateAchievementIsPromoted,
        public Lazy|bool $updateAchievementPoints,
        public Lazy|bool $updateAchievementTitle,
        public Lazy|bool $updateAchievementType,
        public Lazy|bool $updateAnyAchievementSetClaim,
        public Lazy|bool $updateAvatar,
        public Lazy|bool $updateGame,
        public Lazy|bool $updateGameSet,
        public Lazy|bool $updateForumTopic,
        public Lazy|bool $updateMotto,
        public Lazy|bool $viewAchievementLogic,
        public Lazy|bool $viewAnyAchievementSetClaim,
        public Lazy|bool $viewAnyAttachments,
        public Lazy|bool $viewAnyOAuthClients,
        public Lazy|bool $viewDeveloperInterest,
        public Lazy|bool $viewTriageSignals,
    ) {
    }

    public static function fromUser(
        ?User $user,
        // TODO `?Model $triggerable`
        Achievement|Leaderboard|null $triggerable = null,
        ?Game $game = null,
        ?ForumTopic $forumTopic = null,
        ?AchievementSetClaim $claim = null,
        ?GameSet $gameSet = null,
        ?Ticket $ticket = null,
    ): self {
        return new self(
            authorizeForumTopicComments: Lazy::create(fn () => $user
                ? $user->can('authorize', \App\Models\ForumTopicComment::class)
                : false
            ),
            claimTicket: Lazy::create(fn () => $user && $ticket ? $user->can('claim', $ticket) : false),
            createAchievementComments: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? (new AchievementCommentPolicy())->create($user, $triggerable)
                : false
            ),
            createAchievementSetClaims: Lazy::create(fn () => $user ? $user->can('create', [AchievementSetClaim::class, $game]) : false),
            createForumTopicComments: Lazy::create(fn () => $user && $forumTopic
                ? $user->can('create', [\App\Models\ForumTopicComment::class, $forumTopic])
                : false
            ),
            createGameComments: Lazy::create(fn () => $user && $game
                ? (new GameCommentPolicy())->create($user, $game)
                : false
            ),
            createGameForumTopic: Lazy::create(fn () => $user && $game
                ? $user->can('createForumTopic', $game)
                : false
            ),
            createGameScreenshot: Lazy::create(fn () => $user && $game
                ? $user->can('create', [\App\Models\GameScreenshot::class, $game])
                : false
            ),
            createMessageThreads: Lazy::create(fn () => $user ? $user->can('create', \App\Models\MessageThread::class) : false),
            createModerationReports: Lazy::create(fn () => $user ? $user->can('createModerationReports', User::class) : false),
            createOAuthClients: Lazy::create(fn () => $user ? $user->can('create', OAuthClient::class) : false),
            createTicket: Lazy::create(fn () => $user && $triggerable
                ? $user->can('createFor', [Ticket::class, $triggerable])
                : $user?->can('create', Ticket::class) ?? false
            ),
            createTicketAttachments: Lazy::create(fn () => $user ? $user->can('createAttachments', $ticket ?? Ticket::class) : false),
            createTicketComments: Lazy::create(fn () => $user && $ticket
                ? $user->can('create', [TicketComment::class, $ticket])
                : false
            ),
            createUserBetaFeedbackSubmission: Lazy::create(fn () => $user ? $user->can('create', \App\Models\UserBetaFeedbackSubmission::class) : false),
            createUsernameChangeRequest: Lazy::create(fn () => $user ? $user->can('create', \App\Models\UserUsername::class) : false),
            deleteForumTopic: Lazy::create(fn () => $user && $forumTopic ? $user->can('delete', $forumTopic) : false),
            develop: Lazy::create(fn () => $user ? $user->can('develop') : false),
            lockForumTopic: Lazy::create(fn () => $user && $forumTopic ? $user->can('lock', $forumTopic) : false),
            manageAchievements: Lazy::create(fn () => $user ? $user->can('manage', Achievement::class) : false),
            manageAchievementSetClaims: Lazy::create(fn () => $user ? $user->can('manage', AchievementSetClaim::class) : false),
            manageEmulators: Lazy::create(fn () => $user ? $user->can('manage', \App\Models\Emulator::class) : false),
            manageForumTopicComments: Lazy::create(fn () => $user ? $user->can('manage', \App\Models\ForumTopicComment::class) : false),
            manageForumTopics: Lazy::create(fn () => $user ? $user->can('manage', ForumTopic::class) : false),
            manageEvents: Lazy::create(fn () => $user ? $user->can('manage', \App\Models\Event::class) : false),
            manageGameHashes: Lazy::create(fn () => $user ? $user->can('manage', \App\Models\GameHash::class) : false),
            manageGames: Lazy::create(fn () => $user ? $user->can('manage', Game::class) : false),
            manageGameSets: Lazy::create(fn () => $user ? $user->can('manage', GameSet::class) : false),
            manipulateApiKeys: Lazy::create(fn () => $user ? $user->can('manipulateApiKeys', $user) : false),
            manuallyAwardAchievements: Lazy::create(fn () => $user ? $user->can('manuallyAward', PlayerAchievement::class) : false),
            releaseTicketClaim: Lazy::create(fn () => $user && $ticket ? $user->can('releaseClaim', $ticket) : false),
            resetEntireAccount: Lazy::create(fn () => $user ? $user->can('resetEntireAccount', $user) : false),
            reviewAchievementSetClaims: Lazy::create(fn () => $user && $claim
                ? $user->can('review', $claim)
                : false
            ),
            updateAchievementDescription: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('updateField', [$triggerable, 'description'])
                : false
            ),
            updateAchievementIsPromoted: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('updateField', [$triggerable, 'is_promoted'])
                : false
            ),
            updateAchievementPoints: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('updateField', [$triggerable, 'points'])
                : false
            ),
            updateAchievementTitle: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('updateField', [$triggerable, 'title'])
                : false
            ),
            updateAchievementType: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('updateField', [$triggerable, 'type'])
                : false
            ),
            quickEditAchievement: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('quickEdit', $triggerable)
                : false
            ),
            updateAnyAchievementSetClaim: Lazy::create(fn () => $user ? $user->can('updateAny', AchievementSetClaim::class) : false),
            updateAvatar: Lazy::create(fn () => $user ? $user->can('updateAvatar', $user) : false),
            updateForumTopic: Lazy::create(fn () => $user && $forumTopic ? $user->can('update', $forumTopic) : false),
            updateGame: Lazy::create(fn () => $user && $game ? $user->can('update', $game) : false),
            updateGameSet: Lazy::create(fn () => $user && $gameSet ? $user->can('update', $gameSet) : false),
            updateMotto: Lazy::create(fn () => $user ? $user->can('updateMotto', $user) : false),
            viewAchievementLogic: Lazy::create(fn () => $user && $triggerable instanceof Achievement
                ? $user->can('viewLogic', $triggerable)
                : false
            ),
            viewAnyAchievementSetClaim: Lazy::create(fn () => $user ? $user->can('viewAny', AchievementSetClaim::class) : false),
            viewAnyAttachments: Lazy::create(fn () => $user ? $user->can('viewAnyAttachments', Ticket::class) : false),
            viewAnyOAuthClients: Lazy::create(fn () => $user ? $user->can('viewAny', OAuthClient::class) : false),
            viewDeveloperInterest: Lazy::create(fn () => $user && $game
                ? $user->can('viewDeveloperInterest', $game)
                : false
            ),
            viewTriageSignals: Lazy::create(fn () => $user ? $user->can('viewTriageSignals', Ticket::class) : false),
        );
    }
}
