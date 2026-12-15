<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferService;
use Illuminate\Console\Command;

class FlushPlayerSessionHeartbeats extends Command
{
    protected $signature = 'ra:platform:flush-session-heartbeats';
    protected $description = 'Flush buffered player session heartbeats from Redis to the database';

    public function handle(PlayerSessionBufferService $bufferService): void
    {
        $count = $bufferService->flushToDatabase();

        $this->info("Flushed {$count} player session heartbeat records to database.");
    }
}
