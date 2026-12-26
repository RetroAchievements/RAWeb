<?php

declare(strict_types=1);

namespace App\Policies;

use App\Community\Enums\TicketAction;
use App\Community\Enums\TicketKind;
use App\Community\Enums\TicketState;
use App\Exceptions\BannedUserException;
use App\Models\Achievement;
use App\Models\Leaderboard;
use App\Models\PendingAttachment;
use App\Models\PlayerAchievement;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Platform\Actions\GetTicketClaimStatusAction;
use Carbon\Carbon;
use Illuminate\Auth\Access\HandlesAuthorization;

class TicketPolicy
{
    use HandlesAuthorization;

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([
            Role::GAME_HASH_MANAGER,
            Role::TICKET_MANAGER,
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
        ]);
    }

    public function viewAny(?User $user, ?User $ticketsOwner = null): bool
    {
        // Guests cannot view tickets.
        if (!$user) {
            return false;
        }

        // Banned account subpages are hidden from the public. Tickets are the
        // exception, and only for people whose job it is to clean them up.
        if (
            $ticketsOwner?->isBanned()
            && !$user->hasAnyRole([Role::DEVELOPER, Role::MODERATOR, Role::ADMINISTRATOR])
        ) {
            throw new BannedUserException();
        }

        return true;
    }

    public function view(?User $user, Ticket $ticket): bool
    {
        // Guests cannot view tickets.
        if (!$user) {
            return false;
        }

        // Manual unlock requests are private to the player and the people who can actually award the unlock.
        if ($ticket->kind === TicketKind::UnlockRequest) {
            return $user->id === $ticket->reporter_id || $user->can('manuallyAward', PlayerAchievement::class);
        }

        return true;
    }

    public function viewAnyAttachments(User $user): bool
    {
        return config('feature.ticket_attachments') && $this->hasFullAttachmentAccessRole($user);
    }

    public function viewComments(?User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    /**
     * Everyone who can see the reporter's session history on a ticket.
     */
    public function viewHistory(User $user): bool
    {
        return $this->manage($user) || $user->hasAnyRole([
            Role::CHEAT_INVESTIGATOR,
            Role::MANUAL_UNLOCKER,
        ]);
    }

    public function viewTriageSignals(User $user): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
        ]);
    }

    public function create(User $user): bool
    {
        if (!$user->hasVerifiedEmail()) {
            return false;
        }

        if ($user->created_at->diffInHours(Carbon::now(), true) < 24) {
            return false;
        }

        if ($user->is_muted || $user->banned_at) {
            return false;
        }

        // Untracked users are already generally known to have an unlock history
        // that is untrustworthy. Team members are exempt, as they already have an
        // elevated level of trust.
        if (
            $user->unranked_at !== null
            && $user->roles->whereNotIn('name', Role::nonTeamRoles())->isEmpty()
        ) {
            return false;
        }

        return true;
    }

    // TODO `Model $triggerable` and check for `HasVersionedTrigger`
    public function createFor(User $user, Achievement|Leaderboard $triggerable): bool
    {
        if (!$this->create($user)) {
            return false;
        }

        if ($triggerable instanceof Leaderboard) {
            return $this->createLeaderboardTicket($user, $triggerable);
        }

        return $this->createAchievementTicket($user, $triggerable);
    }

    /**
     * Pass null for $ticket to check whether the user can attach files during ticket creation.
     */
    public function createAttachments(User $user, ?Ticket $ticket = null): bool
    {
        if (
            !config('feature.ticket_attachments')
            || $user->isMuted()
            || $user->isBanned()
            || !$user->hasVerifiedEmail()
            || $user->isFreshAccount()
        ) {
            return false;
        }

        if (!$ticket) {
            return true;
        }

        if (!$ticket->state->isOpen()) {
            return false;
        }

        // If devs can't debug triggers, it's pointless to allow uploads.
        if ($ticket->emulator?->can_debug_triggers !== true) {
            return false;
        }

        if ($ticket->attachments()->count() >= (int) config('attachments.max_files_per_attachable')) {
            return false;
        }

        if ($ticket->reporter_id === $user->id) {
            return true;
        }

        // Non-reporters are limited to one attachment per ticket so they cannot
        // exhaust the attachment slots reserved for the reporter.
        return !$this->hasUserUploadedToTicket($user, $ticket);
    }

    /**
     * Downloads stay available even when the upload feature flag is turned off.
     */
    public function downloadAttachments(User $user, Ticket $ticket): bool
    {
        // Intentionally excludes helpers. This policy is meant to answer
        // "can this user download every attachment on this ticket?"
        if ($user->id === $ticket->reporter_id || $user->id === $ticket->assignee_id) {
            return true;
        }

        return $this->hasFullAttachmentAccessRole($user);
    }

    public function update(User $user, Ticket $ticket): bool
    {
        return false;
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return false;
    }

    public function restore(User $user, Ticket $ticket): bool
    {
        return false;
    }

    public function forceDelete(User $user, Ticket $ticket): bool
    {
        return false;
    }

    private function createAchievementTicket(User $user, Achievement $achievement): bool
    {
        // Users must have played the game to be able to create tickets for its achievements.
        return $user->hasPlayedGameForAchievement($achievement);
    }

    private function createLeaderboardTicket(User $user, Leaderboard $leaderboard): bool
    {
        // Users must have played the game to be able to create tickets for its leaderboards.
        // TODO $user->hasPlayedGameForLeaderboard ?
        return $user->hasPlayedGame($leaderboard->game);
    }

    public function updateState(User $user, Ticket $ticket, TicketAction $action): bool
    {
        if ($ticket->kind !== TicketKind::Logic) {
            return false;
        }

        // An update must actually change the ticket state.
        if ($action->targetState() === $ticket->state) {
            return false;
        }

        // This can't be manually set - it relies on a timeout/cooldown occurring from a scheduled job.
        if ($action === TicketAction::NoReplyFromReporter) {
            return false;
        }

        // Muted users can't participate in a ticket beyond closing their own mistaken reports.
        if ($user->isMuted() && $action !== TicketAction::ClosedMistaken) {
            return false;
        }

        // Tickets cannot be reassigned to deleted users.
        if ($action === TicketAction::Request && (!$ticket->reporter || $ticket->reporter->trashed())) {
            return false;
        }

        if ($user->hasAnyRole([Role::DEVELOPER, Role::MODERATOR, Role::ADMINISTRATOR])) {
            return match ($action) {
                TicketAction::Reopen => true,
                TicketAction::Request => $ticket->state === TicketState::Open,

                TicketAction::Resolved,
                TicketAction::Demoted => $ticket->state->isOpen(),

                TicketAction::UnableToDebug => !$ticket->state->isResolved() && !$ticket->emulator?->can_debug_triggers,

                TicketAction::ClosedMistaken,
                TicketAction::NotEnoughInfo,
                TicketAction::WrongRom,
                TicketAction::Network,
                TicketAction::UnableToReproduce,
                TicketAction::AlreadyFixed,
                TicketAction::EmulatorProblem,
                TicketAction::CoveredByAnotherTicket,
                TicketAction::ClosedOther => !$ticket->state->isResolved(),
            };
        }

        if ($user->id !== $ticket->reporter_id) {
            return false;
        }

        return match ($action) {
            TicketAction::ClosedMistaken => in_array(
                $ticket->state,
                [TicketState::Open, TicketState::Request, TicketState::Quarantined],
                true,
            ),
            TicketAction::Reopen => $ticket->is_waiting_on_reporter,
            default => false,
        };
    }

    public function claim(User $user, Ticket $ticket): bool
    {
        if ($ticket->kind !== TicketKind::Logic) {
            return false;
        }

        if (!$user->hasRole(Role::DEVELOPER) || $user->isMuted()) {
            return false;
        }

        if (!$ticket->state->isOpen() || $ticket->assignee_id === $user->id) {
            return false;
        }

        // Devs still working on tickets won't have them claimed away from underneath them.
        return (new GetTicketClaimStatusAction())->execute($ticket)->isClaimable;
    }

    public function releaseClaim(User $user, Ticket $ticket): bool
    {
        return
            $ticket->assignee_id === $user->id
            && $ticket->state->isOpen()
            && $ticket->isClaimed();
    }

    private function hasFullAttachmentAccessRole(User $user): bool
    {
        return $user->hasAnyRole([
            Role::DEVELOPER,
            Role::DEVELOPER_JUNIOR,
            Role::TICKET_MANAGER,
        ]);
    }

    private function hasUserUploadedToTicket(User $user, Ticket $ticket): bool
    {
        $urlLifetimeMinutes = (int) config('attachments.upload_url_lifetime_minutes');

        return
            $ticket->attachments()->where('user_id', $user->id)->exists()
            || PendingAttachment::whereMorphedTo('attachable', $ticket)
                ->where('user_id', $user->id)
                ->where('created_at', '>', now()->subMinutes($urlLifetimeMinutes))
                ->exists();
    }
}
