<?php

namespace App\Platform\Jobs;

use App\Models\Game;
use App\Platform\Actions\UpdateGameAchievementsMetricsAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UpdateGameAchievementsMetricsJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;
    public int $backoff = 10;

    private bool $shouldRecalculateAchievementUnlockCounts = true;

    public function __construct(
        private readonly int $gameId,
        bool $shouldRecalculateAchievementUnlockCounts = true,
    ) {
        $this->shouldRecalculateAchievementUnlockCounts = $shouldRecalculateAchievementUnlockCounts;
    }

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        if (config('queue.default') === 'sync') {
            return '';
        }

        return $this->gameId . ':' . ($this->shouldRecalculateAchievementUnlockCounts ? 'recount' : 'stored-counts');
    }

    /**
     * @return array<int, string>
     */
    public function tags(): array
    {
        return [
            Game::class . ':' . $this->gameId,
        ];
    }

    public function handle(): void
    {
        app()->make(UpdateGameAchievementsMetricsAction::class)
            ->execute(Game::findOrFail($this->gameId), $this->shouldRecalculateAchievementUnlockCounts);
    }
}
