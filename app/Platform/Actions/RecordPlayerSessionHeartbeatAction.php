<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\Game;
use App\Models\GameHash;
use App\Models\User;
use App\Platform\Events\PlayerSessionHeartbeat;
use App\Platform\Events\PlayerSessionResumed;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferService;

class RecordPlayerSessionHeartbeatAction
{
    public function __construct(
        private readonly PlayerSessionBufferService $bufferService,
    ) {
    }

    public function execute(User $user, Game $game, string $message, ?GameHash $gameHash): void
    {
        $heartbeat = new PlayerSessionHeartbeat($user, $game, $message, $gameHash);

        if ($this->bufferService->recordHeartbeat($heartbeat)) {
            PlayerSessionResumed::dispatch($user, $game, $message !== '' ? $message : null);

            return;
        }

        PlayerSessionHeartbeat::dispatch($user, $game, $message, $gameHash);
    }
}
