<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The tag for anything derived from review counts and averages.
 *
 * Separate from RateCache because the two change on completely different
 * schedules: rates move once a day when the scrapers run, reviews whenever
 * somebody has something to say. Sharing one tag would mean every review
 * flushed the rate board, and every scrape flushed the directory ordering.
 */
class OrgRatingsCache
{
    public const TAG = 'org-ratings';

    public static function invalidate(): void
    {
        if (! Cache::getStore() instanceof \Illuminate\Cache\TaggableStore) {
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
        if (! Cache::getStore() instanceof \Illuminate\Cache\TaggableStore) {
            return Cache::remember($key, $ttl, $callback);
        }

        return Cache::tags([self::TAG])->remember($key, $ttl, $callback);
    }
}
