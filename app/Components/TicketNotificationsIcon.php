<?php

declare(strict_types=1);

namespace App\Components;

use App\Community\Enums\TicketState;
use App\Models\User;
use App\Platform\Services\UserTicketCountService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

class TicketNotificationsIcon extends Component
{
    public function __construct(
        public string $class = '',
    ) {
    }

    public function render(): View
    {
        /** @var User $user */
        $user = request()->user();

        $notifications = self::buildNotifications($user);

        $unreadCount = $notifications->filter(fn ($notification) => !($notification['read'] ?? false))->count();

        return view('components.notifications.ticket')
            ->with('notifications', $notifications)
            ->with('count', $unreadCount);
    }

    /**
     * @return Collection<int, array{link: string, title: string, class?: string, read?: bool}>
     */
    private static function buildNotifications(User $user): Collection
    {
        return once(function () use ($user) {
            $userTicketCountService = app(UserTicketCountService::class);

            $notifications = collect();

            // Open ticket notifications
            $openTicketsData = $userTicketCountService->countOpenForAssignee($user);
            $openCount = $openTicketsData[TicketState::Open->value];
            $claimedCount = $openCount ? $userTicketCountService->countClaimedForAssignee($user) : 0;
            $ownCount = max(0, $openCount - $claimedCount);
            if ($ownCount) {
                $notifications->push([
                    'link' => route('tickets.mine'),
                    'title' => $ownCount . ' ' . mb_strtolower(__res('ticket', $ownCount)) . ' for you to resolve',
                    'class' => 'text-danger',
                ]);
            }

            $ticketFeedback = $userTicketCountService->countRequestsForReporter($user);
            if ($ticketFeedback) {
                $notifications->push([
                    'link' => route('tickets.mine'),
                    'title' => $ticketFeedback . ' ' . mb_strtolower(__res('ticket', $ticketFeedback)) . ' awaiting your feedback',
                    'class' => 'text-danger',
                ]);
            }

            if ($claimedCount) {
                $notifications->push([
                    'link' => route('tickets.mine'),
                    'title' => $claimedCount . ' ' . mb_strtolower(__res('ticket', $claimedCount)) . ' you claimed',
                ]);
            }

            if ($openTicketsData[TicketState::Request->value]) {
                $notifications->push([
                    'link' => route('tickets.mine'),
                    'title' => $openTicketsData[TicketState::Request->value] . ' ' . mb_strtolower(__res('ticket', (int) $openTicketsData[TicketState::Request->value])) . ' pending feedback',
                    'read' => true,
                ]);
            }

            return $notifications;
        });
    }
}
