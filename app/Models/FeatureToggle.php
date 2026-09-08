<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class FeatureToggle extends Model
{
    /** @use HasFactory<\Database\Factories\FeatureToggleFactory> */
    use HasFactory;

    protected $fillable = ['key', 'is_enabled'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    private const CACHE_KEY = 'feature_toggles.enabled';

    /**
     * The keys currently switched on.
     *
     * A key with no row at all is off, not on. That way adding a slug to the
     * list of known categories is safe - the page stays hidden until somebody
     * decides it is ready and creates the row.
     *
     * @return array<int, string>
     */
    public static function enabledKeys(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(10),
            fn () => static::query()->where('is_enabled', true)->pluck('key')->all(),
        );
    }

    public static function enabled(string $key): bool
    {
        return in_array($key, self::enabledKeys(), true);
    }
}
