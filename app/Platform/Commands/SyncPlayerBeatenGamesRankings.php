<?php

declare(strict_types=1);

namespace App\Platform\Commands;

use App\Models\PlayerStat;
use App\Models\PlayerStatRanking;
use App\Platform\Actions\SyncPlayerBeatenGamesRankingsAction;
use App\Platform\Enums\PlayerStatRankingKind;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class SyncPlayerBeatenGamesRankings extends Command
{
    protected $signature = 'ra:platform:player:sync-beaten-games-rankings
                            {userIds? : Comma-separated list of user IDs}
                            {--weekly-slice : Only sync players whose ID modulo 7 matches the current day of the week}';
    protected $description = 'Sync beaten games leaderboard rows that have drifted from player stats';

    public function __construct(
        private readonly SyncPlayerBeatenGamesRankingsAction $syncPlayerBeatenGamesRankings,
    ) {
        parent::__construct();
    }

    public function handle(): void
    {
        $filterUserIds = $this->argument('userIds')
            ? array_map('intval', explode(',', $this->argument('userIds')))
            : null;

        $applyFilters = function (Builder $query) use ($filterUserIds): Builder {
            if ($filterUserIds !== null) {
                $query->whereIn('user_id', $filterUserIds);
            }

            // Partition players into 7 daily slices to cover every player once a week.
            if ($this->option('weekly-slice')) {
                $query->whereRaw('user_id % 7 = ?', [now()->dayOfWeek]);
            }

            return $query;
        };

        // Union both tables to catch stale ranking rows whose source stats were deleted.
        $userIds = $applyFilters(PlayerStat::query()->select('user_id')->whereIn('type', PlayerStatRankingKind::AllBeaten->statTypes(null)))
            ->union($applyFilters(PlayerStatRanking::query()->select('user_id')))
            ->pluck('user_id');

        $this->info("Syncing beaten games leaderboard rows for {$userIds->count()} players.");

        $progressBar = $this->output->createProgressBar($userIds->count());

        $correctedUserIds = [];
        foreach ($userIds as $userId) {
            if ($this->syncPlayerBeatenGamesRankings->execute((int) $userId)) {
                $correctedUserIds[] = (int) $userId;
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine();

        if (!empty($correctedUserIds)) {
            Log::warning('Corrected drifted beaten games leaderboard rows', [
                'count' => count($correctedUserIds),
                'userIds' => array_slice($correctedUserIds, 0, 100),
            ]);
        }

        $this->info('Corrected leaderboard rows for ' . count($correctedUserIds) . ' players.');
    }
}
