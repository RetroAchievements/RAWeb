<?php

declare(strict_types=1);

namespace App\Notifications\Ticket;

use App\Enums\UserPreference;
use App\Mail\Services\UnsubscribeService;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class TicketReporterUnlockedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private Ticket $ticket,
        private bool $hasLogicChanged,
    ) {
    }

    /**
     * @return string[]
     */
    public function via(object $notifiable): array
    {
        if (!$this->ticket->ticketable) {
            return [];
        }

        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->ticket->state->isOpen() && !$this->ticket->trashed();
    }

    public function toMail(User $notifiable): MailMessage
    {
        $categoryUrl = app(UnsubscribeService::class)->generateCategoryUrl(
            $notifiable,
            UserPreference::EmailOn_TicketActivity
        );

        $achievement = $this->ticket->getTicketableModel();
        $game = $achievement->getTicketableGame();

        $subject = $this->hasLogicChanged
            ? "Can we close your ticket? ({$game->title})"
            : "Your open ticket needs an update ({$game->title})";

        return (new MailMessage())
            ->subject($subject)
            ->markdown('mail.ticket.reporter-unlocked', [
                'ticket' => $this->ticket,
                'hasLogicChanged' => $this->hasLogicChanged,
                'achievement' => $achievement,
                'game' => $game,
                'noLongerAProblemUrl' => URL::temporarySignedRoute('ticket.no-longer-a-problem', now()->addDays(30), ['ticket' => $this->ticket->id]),
                'replyUrl' => route('ticket.show', ['ticket' => $this->ticket->id]) . '#comments',
                'categoryUrl' => $categoryUrl,
                'categoryText' => 'Unsubscribe from all ticket emails',
            ])
            ->withSymfonyMessage(function ($message) use ($categoryUrl) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$categoryUrl}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
