<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

class CurriculumCacheService
{
    public const CURRICULUM_VERSION_KEY = 'cache_version:curriculum';

    public const SUBSCRIPTION_VERSION_KEY = 'cache_version:subscriptions';

    public const DEFAULT_TTL_SECONDS = 600;

    /**
     * Retrieve or compute a value cached under the current curriculum version.
     */
    public static function rememberCurriculum(string $key, Closure $callback, int $ttl = self::DEFAULT_TTL_SECONDS): mixed
    {
        $version = (int) Cache::get(self::CURRICULUM_VERSION_KEY, 1);

        return Cache::remember("curriculum:v{$version}:{$key}", $ttl, $callback);
    }

    /**
     * Retrieve or compute a value cached under the current subscription version.
     */
    public static function rememberSubscriptions(string $key, Closure $callback, int $ttl = self::DEFAULT_TTL_SECONDS): mixed
    {
        $version = (int) Cache::get(self::SUBSCRIPTION_VERSION_KEY, 1);

        return Cache::remember("subscriptions:v{$version}:{$key}", $ttl, $callback);
    }

    /**
     * Invalidate all curriculum-derived caches immediately on model mutation.
     */
    public static function bumpCurriculumVersion(): void
    {
        $next = (int) Cache::get(self::CURRICULUM_VERSION_KEY, 1) + 1;
        Cache::forever(self::CURRICULUM_VERSION_KEY, $next);
    }

    /**
     * Invalidate all subscription-plan caches immediately on model mutation.
     */
    public static function bumpSubscriptionVersion(): void
    {
        $next = (int) Cache::get(self::SUBSCRIPTION_VERSION_KEY, 1) + 1;
        Cache::forever(self::SUBSCRIPTION_VERSION_KEY, $next);
    }
}
