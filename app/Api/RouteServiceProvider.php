<?php

declare(strict_types=1);

namespace App\Api;

use App\Api\Controllers\CatchAllController;
use App\Api\Controllers\HealthController;
use App\Api\Internal\Controllers\AchievementController as InternalAchievementController;
use App\Api\Middleware\AddContentLengthHeader;
use App\Api\Middleware\BlockBannedUserRequests;
use App\Api\Middleware\LogApiRequest;
use App\Api\Middleware\LogLegacyApiUsage;
use App\Api\Middleware\RequireOAuthReadScope;
use App\Api\Middleware\RequireOAuthTokenWithScope;
use App\Api\Middleware\ServiceAccountOnly;
use App\Api\V1\Controllers\WebApiV1Controller;
use App\Api\V2\Controllers\AchievementController;
use App\Api\V2\Controllers\AchievementOfTheWeekController;
use App\Api\V2\Controllers\AchievementSetClaimController;
use App\Api\V2\Controllers\AchievementSetController;
use App\Api\V2\Controllers\AchievementSetVersionController;
use App\Api\V2\Controllers\EventAchievementController;
use App\Api\V2\Controllers\EventController;
use App\Api\V2\Controllers\GameAchievementDistributionController;
use App\Api\V2\Controllers\GameController;
use App\Api\V2\Controllers\HubController;
use App\Api\V2\Controllers\LeaderboardController;
use App\Api\V2\Controllers\SystemController;
use App\Api\V2\Controllers\TicketController;
use App\Api\V2\Controllers\UserAwardController;
use App\Api\V2\Controllers\UserController;
use App\Enums\OAuthScope;
use App\Http\Concerns\HandlesPublicFileRequests;
use App\Models\Achievement;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use LaravelJsonApi\Core\Exceptions\JsonApiException;
use LaravelJsonApi\Laravel\Facades\JsonApiRoute;

class RouteServiceProvider extends ServiceProvider
{
    use HandlesPublicFileRequests;

    public function boot(): void
    {
        Route::bind('achievement', function ($value) {
            $achievement = Achievement::find($value);

            if (!$achievement) {
                if (request()->is('api/*')) {
                    throw JsonApiException::error([
                        'status' => '404',
                        'code' => 'not_found',
                        'title' => 'Not Found',
                        'detail' => "No achievement found with ID {$value}.",
                    ]);
                }

                throw (new ModelNotFoundException())->setModel(Achievement::class, [$value]);
            }

            return $achievement;
        });
    }

    public function map(): void
    {
        $this->mapApiRoutes();
    }

    protected function mapApiRoutes(): void
    {
        $this->apiRoutes();
        /**
         * legacy comes last to prevent it from being served on other subdomains
         */
        $this->legacyCompatRoutes();
    }

    private function apiRoutes(): void
    {
        /**
         * JSON:API (REST)
         * Served from api subdomain in production to be replaceable eventually
         */
        Route::domain($this->apiDomain())
            ->prefix($this->apiPrefix())
            ->middleware(['api'])
            ->group(function () {

                Route::prefix('v1')->group(function () {
                    Route::middleware(['auth:api-token'])->group(function () {
                        Route::any('{method}', [WebApiV1Controller::class, 'request']);
                    });
                });

                Route::prefix('v2')->group(function () {
                    /**
                     * API token authenticated endpoints (header-based).
                     * Logs all requests to track V2 API usage.
                     */
                    $rateLimit = config('api.v2.rate_limit.requests', 60) . ',' . config('api.v2.rate_limit.minutes', 1);

                    Route::middleware([
                        LogApiRequest::class . ':v2',
                        'auth:api-token-header,oauth',
                        RequireOAuthReadScope::class,
                        AddContentLengthHeader::class,
                        'throttle:' . $rateLimit,
                    ])->group(function () {
                        Route::get('health', [HealthController::class, 'check'])->name('v2.health');

                        Route::get('games/{gameId}/achievement-distribution', GameAchievementDistributionController::class)
                            ->whereNumber('gameId')
                            ->name('v2.games.achievement-distribution');

                        Route::get('event-achievements/achievement-of-the-week', AchievementOfTheWeekController::class)
                            ->name('v2.event-achievements.achievement-of-the-week');
                    });

                    JsonApiRoute::server('v2')
                        ->middleware(
                            LogApiRequest::class . ':v2',
                            'auth:api-token-header,oauth',
                            RequireOAuthReadScope::class,
                            AddContentLengthHeader::class,
                            'throttle:' . $rateLimit
                        )
                        ->resources(function ($server) {
                            $server->resource('achievements', AchievementController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('comments')->only('related');
                                    $relationships->hasMany('playerAchievements')->only('related');
                                    $relationships->hasMany('tickets')->only('related');
                                });

                            $server->resource('achievement-sets', AchievementSetController::class)
                                ->only('show')
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('achievementSetVersions')->only('related');
                                });

                            $server->resource('achievement-set-claims', AchievementSetClaimController::class)
                                ->only('index');

                            $server->resource('achievement-set-versions', AchievementSetVersionController::class)
                                ->only('index');

                            $server->resource('event-achievements', EventAchievementController::class)
                                ->only('index', 'show')
                                ->readOnly();

                            $server->resource('events', EventController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('eventAchievements')->only('related');
                                });

                            $server->resource('games', GameController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('achievementSetClaims')->only('related');
                                    $relationships->hasMany('comments')->only('related');
                                    $relationships->hasMany('hashes')->only('related');
                                    $relationships->hasMany('tickets')->only('related');
                                });

                            $server->resource('hubs', HubController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('games')->only('related');
                                    $relationships->hasMany('links')->only('related');
                                });

                            $server->resource('leaderboards', LeaderboardController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('entries')->only('related');
                                });

                            $server->resource('systems', SystemController::class)
                                ->only('index', 'show')
                                ->readOnly();

                            $server->resource('tickets', TicketController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('comments')->only('related');
                                });

                            $server->resource('user-awards', UserAwardController::class)
                                ->only('index');

                            $server->resource('users', UserController::class)
                                ->only('index', 'show')
                                ->readOnly()
                                ->relationships(function ($relationships) {
                                    $relationships->hasMany('achievementSetClaims')->only('related');
                                    $relationships->hasMany('awards')->only('related');
                                    $relationships->hasMany('followers')->only('related')->middleware(RequireOAuthTokenWithScope::class . ':' . OAuthScope::FollowsRead->value);
                                    $relationships->hasMany('following')->only('related')->middleware(RequireOAuthTokenWithScope::class . ':' . OAuthScope::FollowsRead->value);
                                    $relationships->hasMany('leaderboardEntries')->only('related');
                                    $relationships->hasMany('playerAchievements')->only('related');
                                    $relationships->hasMany('playerAchievementSets')->only('related');
                                    $relationships->hasMany('playerGames')->only('related');
                                    $relationships->hasMany('tickets')->only('related');
                                    $relationships->hasMany('userGameListEntries')->only('related')->middleware(RequireOAuthTokenWithScope::class . ':' . OAuthScope::GameListsRead->value);
                                    $relationships->hasMany('wallComments')->only('related');
                                });
                        });
                });

                /**
                 * Internal API routes for service-to-service communication
                 * Restricted to specific service accounts (eg: RABot).
                 * This is not intended for regular users to access.
                 */
                Route::prefix('internal')->group(function () {
                    $rateLimit = config('api.internal.rate_limit.requests', 60) . ',' . config('api.internal.rate_limit.minutes', 1);

                    Route::middleware([
                        LogApiRequest::class . ':internal',
                        'auth:api-token-header',
                        ServiceAccountOnly::class,
                        AddContentLengthHeader::class,
                        'throttle:' . $rateLimit,
                    ])->group(function () {
                        Route::patch('achievements/{achievement}', [InternalAchievementController::class, 'update'])
                            ->name('internal.achievements.update');

                        Route::get('health', [HealthController::class, 'check'])->name('internal.health');

                        // Add more internal service routes here as needed.
                    });
                });

                /**
                 * Make sure to register a catch-all, too, to prevent the web app from ever responding
                 */
                Route::any('/{path?}', [CatchAllController::class, 'handle'])
                    ->where('path', '^(?!log-viewer(?:/|$)).*');

            });
    }

    private function legacyCompatRoutes(): void
    {
        /**
         * Backwards compatibility for "web" api clients.
         * Only a subset of endpoints that the JSON:API (REST) has.
         * Prefix is always set for those as that's how it used to be.
         * Casing should be handled by web server (API vs api).
         * Always has to be authenticated with an api token.
         */
        Route::middleware(['api', 'auth:api-token', LogLegacyApiUsage::class, BlockBannedUserRequests::class])->prefix('API')->group(function () {
            /**
             * Usually called via GET, should allow POST, too though
             */
            Route::any('{method}.php', fn (string $method) => $this->handleRequest('API/' . $method))->where('path', '(.*)');
            // Route::any('{method}.php', [WebApiV1Controller::class, 'request']);
            // Route::any('{method}', [WebApiV1Controller::class, 'request']);
            /**
             * Nothing to do on root level
             */
            Route::any('/', [CatchAllController::class, 'handle']);
        });
    }

    private function apiDomain(): ?string
    {
        if ($domain = parse_url(config('app.api_url'), PHP_URL_HOST)) {
            return $domain;
        }

        if ($domain = parse_url(config('app.url'), PHP_URL_HOST)) {
            return $domain;
        }

        return null;
    }

    private function apiPrefix(): ?string
    {
        if ($prefix = parse_url(config('app.api_url'), PHP_URL_PATH)) {
            return $prefix;
        }

        return null;
    }
}
