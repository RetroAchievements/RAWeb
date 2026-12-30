<?php

declare(strict_types=1);

namespace App\Platform;

use App\Events\UserDeleted;
use App\Models\GameScreenshot;
use App\Platform\Events\AchievementCreated;
use App\Platform\Events\AchievementDeleted;
use App\Platform\Events\AchievementMoved;
use App\Platform\Events\AchievementPointsChanged;
use App\Platform\Events\AchievementPromoted;
use App\Platform\Events\AchievementRestored;
use App\Platform\Events\AchievementTypeChanged;
use App\Platform\Events\AchievementUnpromoted;
use App\Platform\Events\GameBecamePlayable;
use App\Platform\Events\GameMetricsUpdated;
use App\Platform\Events\GamePlayerGameMetricsUpdated;
use App\Platform\Events\LeaderboardPromoted;
use App\Platform\Events\LeaderboardUnpromoted;
use App\Platform\Events\PlayerAchievementLocked;
use App\Platform\Events\PlayerAchievementUnlocked;
use App\Platform\Events\PlayerBadgeAwarded;
use App\Platform\Events\PlayerBadgeLost;
use App\Platform\Events\PlayerBeatenGamesStatsUpdated;
use App\Platform\Events\PlayerGameAttached;
use App\Platform\Events\PlayerGameBeaten;
use App\Platform\Events\PlayerGameCompleted;
use App\Platform\Events\PlayerGameMetricsUpdated;
use App\Platform\Events\PlayerGameRemoved;
use App\Platform\Events\PlayerMetricsUpdated;
use App\Platform\Events\PlayerRankedStatusChanged;
use App\Platform\Events\PlayerSessionHeartbeat;
use App\Platform\Listeners\DispatchIncrementDeveloperContributionYieldJob;
use App\Platform\Listeners\DispatchUpdateAchievementMetricsJob;
use App\Platform\Listeners\DispatchUpdateDemotedAchievementPlayerMetricsJob;
use App\Platform\Listeners\DispatchUpdateDeveloperContributionYieldJob;
use App\Platform\Listeners\DispatchUpdateGameAchievementUnlockMediansJob;
use App\Platform\Listeners\DispatchUpdateGameBeatenMetricsJob;
use App\Platform\Listeners\DispatchUpdateGameMetricsForGamesPlayedByUserJob;
use App\Platform\Listeners\DispatchUpdateGameMetricsJob;
use App\Platform\Listeners\DispatchUpdateGamePlayerCountJob;
use App\Platform\Listeners\DispatchUpdatePlayerBeatenGamesStatsJob;
use App\Platform\Listeners\DispatchUpdatePlayerGameMetricsJob;
use App\Platform\Listeners\DispatchUpdatePlayerMetricsJob;
use App\Platform\Listeners\DispatchUpdatePlayerPointsStatsJob;
use App\Platform\Listeners\EnsureTriggerVersionedOnPromotion;
use App\Platform\Listeners\NotifyTicketReporterOnLaterUnlock;
use App\Platform\Listeners\RecalculateLeaderboardTopEntriesForUser;
use App\Platform\Listeners\RecordGameBadgeOnGameBecamePlayable;
use App\Platform\Listeners\ResetPlayerProgress;
use App\Platform\Listeners\ResumePlayerSession;
use App\Platform\Listeners\RevalidateMediaContributionBadgeEligibility;
use App\Platform\Listeners\UpdateAuthorYieldUnlocksForUser;
use App\Platform\Listeners\UpdateTotalGamesCount;
use App\Platform\Observers\GameScreenshotObserver;
use App\Platform\Observers\MediaObserver;
use App\Support\Alerts\Listeners\TriggerSuspiciousBeatTimeAlert;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        AchievementCreated::class => [
            DispatchUpdateGameMetricsJob::class, // dispatches GameMetricsUpdated
            RevalidateMediaContributionBadgeEligibility::class,
        ],
        AchievementDeleted::class => [
            DispatchUpdateGameMetricsJob::class, // dispatches GameMetricsUpdated
            DispatchUpdateDemotedAchievementPlayerMetricsJob::class, // dispatches PlayerMetricsUpdated
        ],
        AchievementRestored::class => [
            DispatchUpdateGameMetricsJob::class, // dispatches GameMetricsUpdated
            DispatchUpdateDemotedAchievementPlayerMetricsJob::class, // dispatches PlayerMetricsUpdated
        ],
        AchievementMoved::class => [
            DispatchUpdateGamePlayerCountJob::class,
            DispatchUpdateGameMetricsJob::class, // dispatches GameMetricsUpdated
            RevalidateMediaContributionBadgeEligibility::class,
        ],
        AchievementPromoted::class => [
            DispatchUpdateGamePlayerCountJob::class,
            DispatchUpdateGameMetricsJob::class, // dispatches GameMetricsUpdated
            DispatchUpdateDeveloperContributionYieldJob::class, // dispatches UpdateDeveloperContributionYield
            RevalidateMediaContributionBadgeEligibility::class,
            EnsureTriggerVersionedOnPromotion::class,
            UpdateTotalGamesCount::class,
            // TODO Notify player/developer when moved to AchievementSetPublished event
        ],
        AchievementUnpromoted::class => [
            DispatchUpdateGamePlayerCountJob::class,
            DispatchUpdateGameMetricsJob::class, // dispatches GameMetricsUpdated
            DispatchUpdateDeveloperContributionYieldJob::class, // dispatches UpdateDeveloperContributionYield
            UpdateTotalGamesCount::class,
            // TODO Notify player/developer when moved to AchievementSetUnpublished event
        ],
        AchievementPointsChanged::class => [
            DispatchUpdateGameMetricsJob::class,
            DispatchUpdateDeveloperContributionYieldJob::class, // dispatches UpdateDeveloperContributionYield
            DispatchUpdateAchievementMetricsJob::class,
            DispatchUpdateDemotedAchievementPlayerMetricsJob::class, // dispatches PlayerMetricsUpdated
        ],
        AchievementTypeChanged::class => [
            DispatchUpdateGameMetricsJob::class,
        ],
        GameBecamePlayable::class => [
            RecordGameBadgeOnGameBecamePlayable::class,
        ],
        GameMetricsUpdated::class => [
        ],
        GamePlayerGameMetricsUpdated::class => [
            DispatchUpdateGamePlayerCountJob::class,
            DispatchUpdateGameBeatenMetricsJob::class,
        ],
        LeaderboardPromoted::class => [
            EnsureTriggerVersionedOnPromotion::class,
        ],
        LeaderboardUnpromoted::class => [
        ],
        PlayerAchievementLocked::class => [
            DispatchUpdateAchievementMetricsJob::class,
            DispatchUpdatePlayerGameMetricsJob::class, // dispatches PlayerGameMetricsUpdated
            DispatchIncrementDeveloperContributionYieldJob::class, // dispatches IncrementDeveloperContributionYield
            DispatchUpdateGameAchievementUnlockMediansJob::class,
        ],
        PlayerAchievementUnlocked::class => [
            // dispatches PlayerGameAttached
            // NOTE ResumePlayerSessionAction is executed synchronously during PlayerAchievementUnlockAction
            DispatchUpdateAchievementMetricsJob::class,
            DispatchUpdatePlayerGameMetricsJob::class, // dispatches PlayerGameMetricsUpdated
            DispatchIncrementDeveloperContributionYieldJob::class, // dispatches IncrementDeveloperContributionYield
            DispatchUpdateGameAchievementUnlockMediansJob::class,
            NotifyTicketReporterOnLaterUnlock::class,
        ],
        PlayerBadgeAwarded::class => [
            // TODO Notify player
            DispatchUpdateGameBeatenMetricsJob::class,
            DispatchUpdatePlayerBeatenGamesStatsJob::class, // dispatches PlayerBeatenGamesStatsUpdated
        ],
        PlayerBadgeLost::class => [
            // TODO Notify player
            DispatchUpdateGameBeatenMetricsJob::class,
            DispatchUpdatePlayerBeatenGamesStatsJob::class, // dispatches PlayerBeatenGamesStatsUpdated
        ],
        PlayerGameAttached::class => [
            DispatchUpdatePlayerGameMetricsJob::class, // dispatches PlayerGameMetricsUpdated
        ],
        PlayerGameBeaten::class => [
            // TODO Refactor to AchievementSetBeaten
            // TODO Notify player
            TriggerSuspiciousBeatTimeAlert::class,
        ],
        PlayerGameCompleted::class => [
            // TODO Refactor to AchievementSetCompleted
            // TODO Notify player
        ],
        PlayerGameRemoved::class => [
        ],
        PlayerGameMetricsUpdated::class => [
            DispatchUpdatePlayerMetricsJob::class, // dispatches PlayerMetricsUpdated
        ],
        PlayerMetricsUpdated::class => [
            DispatchUpdatePlayerPointsStatsJob::class,
        ],
        PlayerSessionHeartbeat::class => [
            ResumePlayerSession::class, // dispatches PlayerGameAttached for new entries
        ],
        PlayerRankedStatusChanged::class => [
            DispatchUpdateGameMetricsForGamesPlayedByUserJob::class,
            UpdateAuthorYieldUnlocksForUser::class,
            // TODO Notify player
            DispatchUpdatePlayerBeatenGamesStatsJob::class, // dispatches PlayerBeatenGamesStatsUpdated
            DispatchUpdatePlayerPointsStatsJob::class,
            RecalculateLeaderboardTopEntriesForUser::class,
        ],
        PlayerBeatenGamesStatsUpdated::class => [
        ],
        UserDeleted::class => [
            ResetPlayerProgress::class, // dispatches PlayerGameMetricsUpdated
        ],
    ];

    public function boot(): void
    {
        GameScreenshot::observe(GameScreenshotObserver::class);
        Media::observe(MediaObserver::class);
    }
}
