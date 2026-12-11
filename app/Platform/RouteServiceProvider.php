<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\GameHash;
use App\Models\System;
use App\Platform\Controllers\AchievementController;
use App\Platform\Controllers\Api\AchievementApiController;
use App\Platform\Controllers\Api\GameApiController;
use App\Platform\Controllers\Api\GameScreenshotApiController;
use App\Platform\Controllers\Api\GameSetRequestApiController;
use App\Platform\Controllers\Api\HubApiController;
use App\Platform\Controllers\Api\SystemApiController;
use App\Platform\Controllers\Api\TicketApiController;
use App\Platform\Controllers\Api\TicketAttachmentApiController;
use App\Platform\Controllers\Api\TicketReporterUnlockApiController;
use App\Platform\Controllers\Api\UserDisplayedBadgePreferenceApiController;
use App\Platform\Controllers\Api\UserEventAwardTierPreferenceApiController;
use App\Platform\Controllers\AttachmentController;
use App\Platform\Controllers\EventAwardEarnersController;
use App\Platform\Controllers\EventController;
use App\Platform\Controllers\GameController;
use App\Platform\Controllers\GameHashController;
use App\Platform\Controllers\GameTopAchieversController;
use App\Platform\Controllers\HubController;
use App\Platform\Controllers\PlayerAchievementController;
use App\Platform\Controllers\PlayerGameController;
use App\Platform\Controllers\ReportAchievementIssueController;
use App\Platform\Controllers\SystemController;
use App\Platform\Controllers\TicketController;
use App\Platform\Controllers\UserGameAchievementSetPreferenceController;
use App\Platform\Enums\TicketListScope;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureRateLimiting();

        /*
         * sanitize route model binding patterns
         */
        Route::pattern('achievement', '[0-9]{1,17}');
        Route::pattern('event', '[a-zA-Z0-9-]+'); // self-healing URLs
        Route::pattern('game', '[0-9]{1,17}');
        Route::pattern('system', '[a-zA-Z0-9-]+'); // self-healing URLs
        Route::pattern('systemId', '[0-9]{1,17}');

        /*
         * Don't reference hash identifiers by their raw ID
         */
        Route::bind('gameHash', function ($value) {
            return GameHash::where('md5', $value)->firstOrFail();
        });
    }

    public function map(): void
    {
        $this->mapWebRoutes();
    }

    protected function mapWebRoutes(): void
    {
        Route::middleware(['web', 'csp'])->group(function () {
            Route::group(['prefix' => 'internal-api'], function () {
                Route::get('hub/{gameSet}/games', [HubApiController::class, 'games'])->name('api.hub.game.index');
                Route::get('hub/{gameSet}/games/random', [HubApiController::class, 'randomGame'])->name('api.hub.game.random');

                Route::get('games', [GameApiController::class, 'index'])->name('api.game.index');
                Route::get('games/random', [GameApiController::class, 'random'])->name('api.game.random');

                Route::get('system/{systemId}/games', [SystemApiController::class, 'games'])->name('api.system.game.index');
                Route::get('system/{systemId}/games/random', [SystemApiController::class, 'random'])->name('api.system.game.random');
            });

            Route::middleware(['cacheResponse', 'inertia'])->group(function () {
                Route::get('achievement/{achievement}', [AchievementController::class, 'show'])->name('achievement.show');

                Route::get('event/{event}', [EventController::class, 'show'])->name('event.show');
                Route::get('event/{event}/award-earners', [EventAwardEarnersController::class, 'index'])->name('event.award-earners.index');

                Route::get('game/{game}', [GameController::class, 'show'])->name('game.show');
                Route::get('game/{game}/dev-interest', [GameController::class, 'devInterest'])->name('game.dev-interest');
                Route::get('game/{game}/hashes', [GameHashController::class, 'index'])->name('game.hashes.index');
                Route::get('game/{game}/top-achievers', [GameTopAchieversController::class, 'index'])->name('game.top-achievers.index');
                Route::get('game/{game}/suggestions', [GameController::class, 'suggestSimilar'])->name('game.suggestions.similar');

                Route::get('games', [GameController::class, 'index'])->name('game.index');
                Route::get('games/suggestions', [GameController::class, 'suggestPersonalized'])->name('game.suggestions.personalized');

                Route::get('hub/{gameSet}', [HubController::class, 'show'])->name('hub.show');
                Route::get('hubs', [HubController::class, 'show'])->name('hub.index');

                Route::get('system/{system}/games', [SystemController::class, 'games'])->name('system.game.index');

                Route::get('user/{user}/game/{game}/activity', [PlayerGameController::class, 'activity'])->name('user.game.activity.show');
            });

            // Route::resource('achievements', AchievementController::class)->only('index')->names(['index' => 'achievement.index']);
            // Route::get(
            //     'achievement/{achievement}/players',
            //     [AchievementPlayerController::class, 'index']
            // )->name('achievement.player.index');

            // Route::get('system/{system}{slug?}', [SystemController::class, 'show'])->name('system.show');
            // Route::resource('systems', SystemController::class)->only('index')->names(['index' => 'system.index']);
            /*
             * Note: not allowing to filter achievements on the system level for now
             * stick to games for now
             */
            // Route::get('system/{system}{slug?}/achievements', [SystemController::class, 'achievements'])
            //     ->name('system.achievement.index');

            // Route::get('game/{game}{slug?}', [GameController::class, 'show'])->name('game.show');
            // Route::get('game/{game}/badges', [GameBadgeController::class, 'index'])->name('game.badge.index');
            // Route::get('game/{game}/assets', [GameAssetsController::class, 'index'])->name('game.asset.index');
            // Route::get('game/{game}/players', [GamePlayerController::class, 'index'])->name('game.player.index');
            Route::get('game/random', [GameController::class, 'random'])->name('game.random');

            /**
             * @see Middleware\ValidateSignature::class
             * These are deliberately unauthenticated routes that require a signature to use.
             */
            Route::get('ticket/{ticket}/no-longer-a-problem', [TicketController::class, 'noLongerAProblem'])
                ->middleware(['inertia', 'signed'])
                ->name('ticket.no-longer-a-problem');
            Route::post('ticket/{ticket}/no-longer-a-problem', [TicketController::class, 'closeAsNoLongerAProblem'])
                ->middleware('signed')
                ->name('ticket.no-longer-a-problem.close');

            // Route::get('create', CreateController::class)->name('create');
            // Route::resource('developers', DeveloperController::class)->only('index');

            // Route::resource('game-hashes', GameHashController::class)->only('index')->names(['index' => 'game-hash.index']);

            // Route::resource('leaderboards', LeaderboardController::class)->only('index')->names(['index' => 'leaderboard.index']);
            // Route::resource('leaderboard', LeaderboardController::class)->only('show');

            // Route::get('user/{user}/history', [PlayerHistoryController::class, 'show'])->name('user.history');

            // Route::resource('user.achievements', PlayerAchievementController::class)->only('index')->names(['index' => 'user.achievement.index']);
            // Route::resource('user.games', PlayerGameController::class)->only('index')->names(['index' => 'user.game.index']);
            // Route::resource('user.game', PlayerGameController::class)->only('show');

            // Route::resource('user.badges', PlayerBadgeController::class)->only('index')->names(['index' => 'user.badge.index']);
            // Route::resource('user.badge', PlayerBadgeController::class)->only('show');

            // Route::get('tools', [ToolController::class, 'index'])->name('tool.index');
            // Route::get('tool/hash-check', [ToolController::class, 'hashCheck'])->name('tool.hash-check');

            Route::group([
                'middleware' => ['auth'], // TODO: 'verified'
            ], function () {
                Route::group([
                    'prefix' => 'internal-api',
                ], function () {
                    Route::patch('achievement/{achievement}', [AchievementApiController::class, 'update'])
                        ->name('api.achievement.update');

                    Route::post('game/{game}/set-request', [GameSetRequestApiController::class, 'store'])->name('api.game.set-request.store');
                    Route::delete('game/{game}/set-request', [GameSetRequestApiController::class, 'destroy'])->name('api.game.set-request.destroy');
                    Route::post('game/{game}/topic', [GameApiController::class, 'generateOfficialForumTopic'])->name('api.game.forum-topic.create');

                    Route::delete('user/game/{game}', [PlayerGameController::class, 'destroy'])->name('api.user.game.destroy');
                    Route::delete('user/achievement/{achievement}', [PlayerAchievementController::class, 'destroy'])->name('api.user.achievement.destroy');
                    Route::delete('user/progress', [PlayerGameController::class, 'destroyAll'])->name('api.user.progress.destroy');

                    Route::put('user/game-achievement-set/preferences', [UserGameAchievementSetPreferenceController::class, 'update'])
                        ->name('api.user.game-achievement-set.preferences.update');

                    Route::put('user/event-award-tier-preference', [UserEventAwardTierPreferenceApiController::class, 'update'])
                        ->name('api.user.event-award-tier-preference.update');

                    Route::get('user/games/{game}/selectable-badges', [UserDisplayedBadgePreferenceApiController::class, 'gameSelectableBadges'])
                        ->name('api.user.mastery-badge-preference.index');
                    Route::post('user/mastery-badge-preference', [UserDisplayedBadgePreferenceApiController::class, 'updateGameBadge'])
                        ->name('api.user.mastery-badge-preference.update');

                    Route::get('user/media-contribution/selectable-tiers', [UserDisplayedBadgePreferenceApiController::class, 'mediaContributionSelectableTiers'])
                        ->name('api.user.media-contribution-tier-preference.index');
                    Route::put('user/media-contribution/tier-preference', [UserDisplayedBadgePreferenceApiController::class, 'updateMediaContributionTier'])
                        ->name('api.user.media-contribution-tier-preference.update');

                    Route::get('tickets', [TicketApiController::class, 'index'])->name('api.ticket.index');
                    Route::post('ticket', [TicketApiController::class, 'store'])->name('api.ticket.store');
                    Route::patch('ticket/{ticket}/state', [TicketApiController::class, 'updateState'])->name('api.ticket.state.update');
                    Route::post('ticket/{ticket}/claim', [TicketApiController::class, 'claim'])->name('api.ticket.claim.store');
                    Route::delete('ticket/{ticket}/claim', [TicketApiController::class, 'releaseClaim'])->name('api.ticket.claim.destroy');
                    Route::post('ticket/{ticket}/reporter-unlock', [TicketReporterUnlockApiController::class, 'store'])
                        ->name('api.ticket.reporter-unlock.store');

                    Route::post('ticket/{ticket}/attachment-upload', [TicketAttachmentApiController::class, 'requestUpload'])
                        ->middleware('throttle:ticket-attachments')
                        ->name('api.ticket.attachment-upload.store');
                    Route::post('ticket/{ticket}/attachment', [TicketAttachmentApiController::class, 'store'])
                        ->middleware('throttle:ticket-attachments')
                        ->name('api.ticket.attachment.store');
                    Route::delete('ticket/{ticket}/attachment/{attachment}', [TicketAttachmentApiController::class, 'destroy'])
                        ->scopeBindings()
                        ->middleware('throttle:ticket-attachments')
                        ->name('api.ticket.attachment.destroy');

                    Route::post('game/{game}/screenshots', [GameScreenshotApiController::class, 'store'])
                        ->middleware('throttle:10,1')
                        ->name('api.game-screenshot.store');

                    Route::delete('game/{game}/screenshots/{gameScreenshot}', [GameScreenshotApiController::class, 'destroy'])
                        ->middleware('throttle:10,1')
                        ->name('api.game-screenshot.destroy');
                });

                Route::get('attachment/{attachment}/download', [AttachmentController::class, 'download'])
                    ->middleware('throttle:attachment-downloads')
                    ->name('attachment.download');

                Route::middleware(['inertia'])->group(function () {
                    Route::get('achievement/{achievement}/report-issue', [ReportAchievementIssueController::class, 'index'])->name('achievement.report-issue');
                    Route::get('achievement/{achievement}/tickets/create', [TicketController::class, 'create'])->name('achievement.tickets.create');

                    Route::get('tickets/mine', [TicketController::class, 'mine'])->name('tickets.mine');
                    Route::get('tickets/subscribed', [TicketController::class, 'subscribed'])
                        ->defaults('scope', TicketListScope::SubscribedBy->value)
                        ->name('tickets.subscribed');
                    Route::get('tickets', [TicketController::class, 'index'])
                        ->defaults('scope', TicketListScope::All->value)
                        ->name('tickets.index');
                    Route::get('game/{game}/tickets', [TicketController::class, 'forGame'])
                        ->defaults('scope', TicketListScope::Game->value)
                        ->name('game.tickets');
                    Route::get('achievement/{achievement}/tickets', [TicketController::class, 'forAchievement'])
                        ->defaults('scope', TicketListScope::Achievement->value)
                        ->name('achievement.tickets');
                    Route::get('user/{user}/tickets', [TicketController::class, 'forAssignee'])
                        ->withTrashed()
                        ->defaults('scope', TicketListScope::AssignedTo->value)
                        ->name('developer.tickets');
                    Route::get('user/{user}/tickets/created', [TicketController::class, 'forReporter'])
                        ->defaults('scope', TicketListScope::ReportedBy->value)
                        ->name('user.tickets.created');
                    Route::get('user/{user}/tickets/feedback', [TicketController::class, 'forAwaitingReporter'])
                        ->defaults('scope', TicketListScope::AwaitingReporter->value)
                        ->name('reporter.tickets');
                    Route::get('user/{user}/tickets/resolved', [TicketController::class, 'forResolver'])
                        ->defaults('scope', TicketListScope::ResolvedBy->value)
                        ->name('developer.tickets.resolved');

                    Route::get('ticket/{ticket}', [TicketController::class, 'show'])->name('ticket.show');
                });
            });
        });
    }

    private function configureRateLimiting(): void
    {
        // Each file takes 2 requests (presign + register), therefore 5 files need 10 requests.
        // Allow 12 per minute to leave room for a retry.
        RateLimiter::for('ticket-attachments', fn (Request $request) => Limit::perMinute(12)->by((string) $request->user()?->getAuthIdentifier()));

        // Each download writes an activity-log row. No one clicks 60 file links in a minute.
        RateLimiter::for('attachment-downloads', fn (Request $request) => Limit::perMinute(60)->by((string) $request->user()?->getAuthIdentifier()));
    }
}
