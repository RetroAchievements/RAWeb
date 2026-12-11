<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Achievement;
use App\Models\Ticket;
use App\Models\User;
use App\Platform\Services\UserAgentService;

class ResolveTicketAttachmentEmulatorAction
{
    public function __construct(
        private readonly UserAgentService $userAgentService,
    ) {
    }

    /**
     * Reporters switch emulators after creating a ticket 15% of the time.
     * We'll assume the metadata from their most recent session is what
     * should be associated with their attachments.
     *
     * @return array{emulatorId: int|null, emulatorVersion: string|null, emulatorCore: string|null}
     */
    public function execute(Ticket $ticket, User $uploader): array
    {
        $isReporter = $uploader->id === $ticket->reporter_id;

        $ticketable = $ticket->getTicketableModel();
        $gameIds = $ticketable instanceof Achievement
            ? $ticketable->getRelatedGameIds()
            : [$ticketable->game_id];

        $userAgent = $uploader->playerSessions()
            ->whereIn('game_id', $gameIds)
            ->when($isReporter, fn ($query) => $query->where('updated_at', '>', $ticket->created_at))
            ->whereNotNull('user_agent')
            ->orderByDesc('updated_at')
            ->value('user_agent');

        $decoded = $userAgent ? $this->userAgentService->decode($userAgent) : null;
        $emulatorUserAgent = $this->userAgentService->getEmulatorUserAgent($decoded);

        if ($decoded && $emulatorUserAgent) {
            return [
                'emulatorId' => $emulatorUserAgent->emulator_id,
                'emulatorVersion' => $decoded['clientVersion'] === 'Unknown' ? null : $decoded['clientVersion'],
                'emulatorCore' => $decoded['clientVariation'] ?? null,
            ];
        }

        if ($isReporter) {
            return [
                'emulatorId' => $ticket->emulator_id,
                'emulatorVersion' => $ticket->emulator_version,
                'emulatorCore' => $ticket->emulator_core,
            ];
        }

        return [
            'emulatorId' => null,
            'emulatorVersion' => null,
            'emulatorCore' => null,
        ];
    }
}
