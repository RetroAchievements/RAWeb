<?php

declare(strict_types=1);

namespace App\Platform\Commands;

use App\Models\Game;
use App\Platform\Actions\UpdateGamePlayerCountAction;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Log;

class UpdateGamePlayerCount extends Command
{
    protected $signature = 'ra:platform:game:update-player-count
                            {gameIds? : Optional comma-separated list of game IDs}
                            {--weekly-slice : Only recount games whose ID modulo 7 matches the current day of the week}';
    protected $description = "Update player count metrics for all games or a comma-separated list of game IDs";

    public function __construct(
        private readonly UpdateGamePlayerCountAction $updateGamePlayerCount,
    ) {
        parent::__construct();
    }

    public function handle(): void
    {
        $query = Game::query();

        $gameIds = null;
        if ($this->argument('gameIds')) {
            $gameIds = collect(explode(',', $this->argument('gameIds')))->map(fn ($id) => (int) $id);
            $query->whereIn('id', $gameIds);
        }

        if ($this->option('weekly-slice')) {
            // Partition the games library into 7 daily slices to cover every game once a week.
            $query->whereRaw('id % 7 = ?', [now()->dayOfWeek]);
        }

        $totalGames = $query->count();

        if ($totalGames === 0) {
            $this->info('No games found.');

            return;
        }

        $this->info("Processing {$totalGames} games...");

        $progressBar = $this->output->createProgressBar($totalGames);
        $progressBar->start();

        $processed = 0;

        $query->chunk(100, function ($games) use (&$processed, $progressBar) {
            foreach ($games as $game) {
                try {
                    $this->updateGamePlayerCount->execute($game, shouldLogCorrection: true);
                } catch (LockTimeoutException) {
                    // Skip locked games to keep the batch moving. They'll get covered by the next scheduled pass.
                    Log::warning('Skipped game player count recount due to an active lock', ['gameId' => $game->id]);
                }

                $processed++;
                $progressBar->advance();
            }
        });

        $progressBar->finish();
        $this->newLine(2);

        $this->info("Processed {$totalGames} games successfully.");
    }
}
