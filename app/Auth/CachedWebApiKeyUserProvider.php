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

    private const REVOKED_MARKER = 'revoked';

    private const UNCACHED_ATTRIBUTES = [
        'password',
        'legacy_salted_password',
        'connect_token',
        'remember_token',
    ];

    public static function revoke(#[SensitiveParameter] ?string $webApiKey): void
    {
        if ($webApiKey) {
            Cache::put(CacheKey::buildWebApiKeyUserCacheKey($webApiKey), self::REVOKED_MARKER, self::CACHE_TTL_SECONDS);
        }
    }

    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        $webApiKey = $credentials['web_api_key'] ?? null;
        if (!is_string($webApiKey) || count($credentials) !== 1) {
            return parent::retrieveByCredentials($credentials);
        }

        $cacheKey = CacheKey::buildWebApiKeyUserCacheKey($webApiKey);

        $attributes = Cache::get($cacheKey);
        if (!is_array($attributes)) {
            $user = parent::retrieveByCredentials($credentials);
            if (!$user) {
                return null;
            }

            $attributes = Arr::except($user->getAttributes(), self::UNCACHED_ATTRIBUTES);

            Cache::add($cacheKey, $attributes, self::CACHE_TTL_SECONDS);
        }

        $model = $this->createModel();

        return $model->newFromBuilder($attributes, $model->getConnection()->getName());
    }
}
