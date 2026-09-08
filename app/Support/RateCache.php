<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The one tag every cache entry derived from rate data is stored under.
 *
 * Centralised so the tag name is not duplicated - and eventually typo'd -
 * across each model's booted() hook. A typo'd tag does not fail loudly; it
 * quietly serves stale rates until someone notices the numbers are yesterday's.
 *
 * Tags need a taggable store. On the array/file drivers used in some test
 * runs there are none, so both calls degrade to a no-op rather than throwing:
 * a test asserting on rates should fail because the rates are wrong, not
 * because the cache driver cannot tag.
 */
class RateCache
{
    public const TAG = 'rates';

    public static function invalidate(): void
    {
        if (! self::supportsTags()) {
            Cache::flush();

            return;
        }

        Cache::tags([self::TAG])->flush();
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    public static function remember(string $key, \DateTimeInterface|int $ttl, \Closure $callback): mixed
    {
        if (! self::supportsTags()) {
            return Cache::remember($key, $ttl, $callback);
        }

        return Cache::tags([self::TAG])->remember($key, $ttl, $callback);
    }

    private static function supportsTags(): bool
    {
        return Cache::getStore() instanceof \Illuminate\Cache\TaggableStore;
    }
}
