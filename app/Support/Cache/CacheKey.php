<?php

declare(strict_types=1);

namespace App\Support\Cache;

class CacheKey
{
    public const SystemMenuList = 'ui:menu:systems:v3';
    public const ModerationWatchlistTerms = 'moderation:watchlist-terms:v1';

    public static function buildGameCardDataCacheKey(int $gameId): string
    {
        return self::buildNormalizedCacheKey("game", $gameId, "card-data");
    }

    public static function buildGameOpenTicketsCacheKey(int $gameId, bool $isPromoted): string
    {
        return self::buildNormalizedCacheKey("game", $gameId, "open-ticket-count", [
            $isPromoted ? "published" : "unpublished",
        ]);
    }

    public static function buildGameSetBreadcrumbsCacheKey(int $gameSetId): string
    {
        return self::buildNormalizedCacheKey("game-set", $gameSetId, "breadcrumbs2");
    }

    public static function buildSystemGamesListCacheKey(int $systemId): string
    {
        return self::buildNormalizedCacheKey("system", $systemId, "games-list");
    }

    public static function buildHomePageClaimsCacheKey(string $claimStatus, int $count): string
    {
        return self::buildNormalizedCacheKey("home-page", "claims", $claimStatus, [$count]);
    }

    public static function buildUserLastLoginCacheKey(string $username): string
    {
        return self::buildNormalizedUserCacheKey($username, "last-login");
    }

    public static function buildUserCardDataCacheKey(string $username): string
    {
        return self::buildNormalizedUserCacheKey($username, "card-data");
    }

    public static function buildUserRequestTicketsCacheKey(int $userId): string
    {
        return self::buildNormalizedCacheKey("user", $userId, "request-tickets");
    }

    public static function buildUserOpenTicketsCacheKey(int $userId): string
    {
        return self::buildNormalizedCacheKey("user", $userId, "open-tickets");
    }

    public static function buildUserClaimedTicketsCacheKey(int $userId): string
    {
        return self::buildNormalizedCacheKey("user", $userId, "claimed-tickets");
    }

    public static function buildUserExpiringClaimsCacheKey(string $username): string
    {
        return self::buildNormalizedUserCacheKey($username, "expiring-claims");
    }

    public static function buildUserMaskedForumAuthorIdsCacheKey(int $userId): string
    {
        $teamAccountUsernames = array_keys(config('teams.accounts', []));
        sort($teamAccountUsernames);

        return self::buildNormalizedCacheKey("user", $userId, "masked-forum-author-ids", [
            substr(md5(implode(',', $teamAccountUsernames)), 0, 8),
        ]);
    }

    public static function buildWebApiKeyUserCacheKey(string $webApiKey): string
    {
        // Hash the key to keep raw web API keys out of cache key names.
        // The DB matches keys case-insensitively.
        return self::buildNormalizedCacheKey("web-api-key", hash('sha256', strtolower($webApiKey)), "user");
    }

    public static function buildUnsubscribeUndoTokenCacheKey(string $token): string
    {
        return self::buildNormalizedCacheKey("unsubscribe", "undo", $token);
    }

    public static function buildUserBetaVisitsCacheKey(string $username, string $betaName): string
    {
        return self::buildNormalizedUserCacheKey($username, "beta-visits", [$betaName]);
    }

    /**
     * @param array<int, string> $awardKinds
     */
    public static function buildRecentGameAwardsTotalCacheKey(?string $targetDate = null, array $awardKinds = []): string
    {
        $kinds = array_unique($awardKinds);
        sort($kinds);

        return self::buildNormalizedCacheKey('api', 'recent-game-awards', 'total', [
            $targetDate ?: 'all',
            $kinds ? implode(',', $kinds) : 'all',
        ]);
    }

    /**
     * Constructs a normalized cache key.
     *
     * This function creates a cache key for a specific entity with a given kind and optional parameters.
     * Cache keys follow the format: "entityKind:12345:keyKind:{param1}:{param2}".
     *
     * @param string $entityKind the kind of entity to cache data for (eg: "user", "game", "achievement")
     * @param string|int $identifier the unique id associated with this entity (eg: 12345, "Scott")
     * @param string $keyKind the specific kind of data being cached (eg: "card-data")
     */
    private static function buildNormalizedCacheKey(
        string $entityKind,
        string|int $identifier,
        string $keyKind,
        array $params = [],
    ): string {
        $cacheKey = "$entityKind:$identifier:$keyKind";
        if (count($params) > 0) {
            $colonSeparatedParams = implode(':', $params);
            $cacheKey .= ":$colonSeparatedParams";
        }

        return $cacheKey;
    }

    /**
     * Constructs a normalized user cache key.
     *
     * This function creates a cache key for a specific user with a specified kind and optional parameters.
     * The username is case-corrected to ensure superfluous cache entries for the same user are not created.
     * Cache keys follow the format: "user:{lowercase username}:{key kind}:{optional colon-separated parameters}".
     *
     * Use the function like this:
     * ```php
     * $cacheKey = CacheKey::constructNormalizedUserCacheKey("UserName", "gameUnlocks", [$gameID, $flags]);
     * ```
     * This generates a cache key like: "user:username:gameUnlocks:{gameID}:{flags}".
     *
     * @param string $keyKind the specific kind of data being cached (eg: "card-data")
     */
    private static function buildNormalizedUserCacheKey(string $forUsername, string $keyKind, array $params = []): string
    {
        $normalizedUsername = strtolower($forUsername);

        return self::buildNormalizedCacheKey("user", $normalizedUsername, $keyKind, $params);
    }
}
