<?php

declare(strict_types=1);

namespace App\Auth;

use App\Support\Cache\CacheKey;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use SensitiveParameter;

/**
 * Web API clients poll every few seconds with the same key. Caching the
 * key's user for a short time skips a `users` query on most requests.
 */
class CachedWebApiKeyUserProvider extends EloquentUserProvider
{
    private const CACHE_TTL_SECONDS = 60;

    private const UNCACHED_ATTRIBUTES = [
        'password',
        'legacy_salted_password',
        'connect_token',
        'remember_token',
    ];

    public static function forget(#[SensitiveParameter] ?string $webApiKey): void
    {
        if ($webApiKey) {
            Cache::forget(CacheKey::buildWebApiKeyUserCacheKey($webApiKey));
        }
    }

    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        $webApiKey = $credentials['web_api_key'] ?? null;
        if (!is_string($webApiKey) || count($credentials) !== 1) {
            return parent::retrieveByCredentials($credentials);
        }

        // An unknown key stores null, which always reads back as a miss.
        $attributes = Cache::remember(
            CacheKey::buildWebApiKeyUserCacheKey($webApiKey),
            self::CACHE_TTL_SECONDS,
            function () use ($credentials): ?array {
                $user = parent::retrieveByCredentials($credentials);

                return $user ? Arr::except($user->getAttributes(), self::UNCACHED_ATTRIBUTES) : null;
            },
        );

        if (!$attributes) {
            return null;
        }

        $model = $this->createModel();

        return $model->newFromBuilder($attributes, $model->getConnection()->getName());
    }
}
