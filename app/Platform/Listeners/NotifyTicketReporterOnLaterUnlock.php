<?php

declare(strict_types=1);

namespace App\Platform\Listeners;

use App\Community\Enums\TicketSignal;
use App\Community\Enums\TicketType;
use App\Enums\UserPreference;
use App\Models\Comment;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Ticket\TicketReporterUnlockedNotification;
use App\Platform\Actions\FindLaterReporterUnlocksAction;
use App\Platform\Actions\RefreshTicketSignalVerdictsAction;
use App\Platform\Events\PlayerAchievementUnlocked;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;

/**
 * Logs and emails the reporter when they unlock an achievement they
 * have an open "did not trigger" ticket on.
 */
class NotifyTicketReporterOnLaterUnlock implements ShouldQueue
{
    public function shouldQueue(PlayerAchievementUnlocked $event): bool
    {
        return $this->unnotifiedTicketsQuery($event)->exists();
    }

    public function handle(PlayerAchievementUnlocked $event): void
    {
        $tickets = $this->unnotifiedTicketsQuery($event)->get();
        $laterUnlockByTicketId = (new FindLaterReporterUnlocksAction())->execute($tickets);

        $ticketsToNotify = $tickets->filter(fn (Ticket $ticket) => isset($laterUnlockByTicketId[$ticket->id]))->values();
        if ($ticketsToNotify->isEmpty()) {
            return;
        }

        // Refresh verdicts before recording the audit event so a failed job retry still processes these tickets.
        $signalsByTicketId = (new RefreshTicketSignalVerdictsAction())->execute($ticketsToNotify);

        if (!BitSet($event->user->preferences_bitfield, UserPreference::EmailOn_TicketActivity)) {
            return;
        }

        $serverUser = User::findOrFail(Comment::SYSTEM_USER_ID);

        foreach ($ticketsToNotify as $ticket) {
            activity()
                ->causedBy($serverUser)
                ->performedOn($ticket)
                ->event(Ticket::REPORTER_UNLOCKED_EVENT)
                ->log(Ticket::REPORTER_UNLOCKED_EVENT);

            $hasLogicChanged = in_array(TicketSignal::EarnedAfterLogicChange, $signalsByTicketId[$ticket->id]?->kinds ?? [], true);

            $event->user->notify(new TicketReporterUnlockedNotification($ticket, $hasLogicChanged));
        }
    }

    /**
     * Players who unlock casual first and hardcore later fire this event twice.
     * Only notify once per ticket.
     *
     * @return Builder<Ticket>
     */
    private function unnotifiedTicketsQuery(PlayerAchievementUnlocked $event): Builder
    {
        return Ticket::forAchievement($event->achievement)
            ->open()
            ->where('reporter_id', $event->user->id)
            ->where('type', TicketType::DidNotTrigger)
            ->when(!$event->hardcore, fn (Builder $query) => $query->where('hardcore', false))
            ->whereDoesntHave('auditLog', fn (Builder $auditQuery) => $auditQuery->where('event', Ticket::REPORTER_UNLOCKED_EVENT));
    }
}
