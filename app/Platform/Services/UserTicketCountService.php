<?php

declare(strict_types=1);

namespace App\Platform\Services;

use App\Community\Enums\TicketState;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Cache\CacheKey;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class UserTicketCountService
{
    private const TTL_HOURS = 20;

    /**
     * @return array{string: int}
     */
    public function countOpenForAssignee(User $ticketAssignee): array
    {
        return Cache::remember(
            CacheKey::buildUserOpenTicketsCacheKey($ticketAssignee->id),
            Carbon::now()->addHours(self::TTL_HOURS),
            function () use ($ticketAssignee): array {
                $retVal = [
                    TicketState::Open->value => 0,
                    TicketState::Request->value => 0,
                ];

                $counts = Ticket::query()
                    ->forAssignee($ticketAssignee)
                    ->whereIn('state', [TicketState::Open, TicketState::Request])
                    ->select('state', DB::raw('count(*) as Count'))
                    ->groupBy('state')
                    ->pluck('Count', 'state');

                foreach ($counts as $state => $count) {
                    $retVal[$state] = (int) $count;
                }

                return $retVal;
            },
        );
    }

    public function countClaimedForAssignee(User $ticketAssignee): int
    {
        return (int) Cache::remember(
            CacheKey::buildUserClaimedTicketsCacheKey($ticketAssignee->id),
            Carbon::now()->addHours(self::TTL_HOURS),
            fn (): int => Ticket::forAssignee($ticketAssignee)->awaitingDeveloper()->claimed()->count(),
        );
    }

    public function formatOpenForAssignee(User $ticketAssignee): string
    {
        $openTicketCount = array_sum($this->countOpenForAssignee($ticketAssignee));
        $claimedTicketCount = $openTicketCount ? Ticket::forAssignee($ticketAssignee)->open()->claimed()->count() : 0;
        if (!$claimedTicketCount) {
            return localized_number($openTicketCount);
        }

        $ownTicketCount = max(0, $openTicketCount - $claimedTicketCount);

        return localized_number($ownTicketCount) . ' (' . localized_number($claimedTicketCount) . ' claimed)';
    }

    /**
     * Count tickets in the Request state where the given user is the reporter.
     */
    public function countRequestsForReporter(User $reporter): int
    {
        return (int) Cache::remember(
            CacheKey::buildUserRequestTicketsCacheKey($reporter->id),
            Carbon::now()->addHours(self::TTL_HOURS),
            fn (): int => Ticket::where('state', TicketState::Request)
                ->where('reporter_id', $reporter->id)
                ->count(),
        );
    }

    public function clearForUserId(int $userId): void
    {
        Cache::forget(CacheKey::buildUserRequestTicketsCacheKey($userId));
        Cache::forget(CacheKey::buildUserOpenTicketsCacheKey($userId));
        Cache::forget(CacheKey::buildUserClaimedTicketsCacheKey($userId));
    }

    /**
     * Bulk cachebust over a set of user ids.
     * Used by code paths that mutate ticket rows in bulk and therefore bypass Eloquent events / observers.
     */
    public function clearForUserIds(iterable $userIds): void
    {
        foreach ($userIds as $userId) {
            try {
                $this->clearForUserId((int) $userId);
            } catch (Throwable) {
                // swallow the error if this fails, it's no big deal
            }
        }
    }
}
