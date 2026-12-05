<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\PlayerAchievement;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds post-report unlocks earned by each ticket's reporter.
 * Manual unlocks are excluded.
 */
class FindLaterReporterUnlocksAction
{
    /**
     * @param Collection<int, Ticket> $tickets
     * @return array<int, PlayerAchievement> the reporter's own (not manual) unlock keyed by ticket id, only when it happened after the ticket was created
     */
    public function execute(Collection $tickets): array
    {
        $ticketsWithReporter = $tickets->filter(fn (Ticket $ticket) => $ticket->reporter_id !== null);
        if ($ticketsWithReporter->isEmpty()) {
            return [];
        }

        $unlocksByUserAndAchievement = PlayerAchievement::query()
            ->leftJoin('triggers', 'triggers.id', '=', 'player_achievements.trigger_id')
            ->whereNull('unlocker_id')
            ->whereIn('player_achievements.user_id', $ticketsWithReporter->pluck('reporter_id')->unique()->values())
            ->whereIn('achievement_id', $ticketsWithReporter->pluck('ticketable_id')->unique()->values())
            ->whereNotNull('unlocked_effective_at')
            ->get([
                'player_achievements.user_id',
                'achievement_id',
                'unlocked_at',
                'unlocked_effective_at',
                'trigger_id',
                'triggers.version as trigger_version',
            ])
            ->keyBy(fn (PlayerAchievement $unlock) => "{$unlock->user_id}:{$unlock->achievement_id}");

        $laterReporterUnlockByTicketId = [];
        foreach ($ticketsWithReporter as $ticket) {
            $reporterUnlock = $unlocksByUserAndAchievement->get("{$ticket->reporter_id}:{$ticket->ticketable_id}");
            if ($reporterUnlock?->unlocked_effective_at->greaterThan(Carbon::parse($ticket->created_at))) {
                $laterReporterUnlockByTicketId[$ticket->id] = $reporterUnlock;
            }
        }

        return $laterReporterUnlockByTicketId;
    }
}
