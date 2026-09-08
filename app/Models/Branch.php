<?php

namespace App\Models;

use App\Support\OpeningHours;
use App\Support\RateCache;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Branch extends Model
{
    /** @use HasFactory<\Database\Factories\BranchFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id', 'name', 'address', 'city',
        'latitude', 'longitude', 'is_active', 'opening_hours',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'opening_hours' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    // Only the fields the rate board actually reads - the city filter and
    // whether the branch counts at all. A branch renaming itself should not
    // flush rate data that does not depend on its name.
    protected static function booted(): void
    {
        static::saved(function (self $branch) {
            if ($branch->wasChanged(['is_active', 'city', 'opening_hours', 'latitude', 'longitude'])) {
                RateCache::invalidate();
            }
        });
        static::deleted(fn () => RateCache::invalidate());
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    #[Scope]
    protected function located(Builder $query): void
    {
        $query->whereNotNull('latitude')->whereNotNull('longitude');
    }

    public function hours(): OpeningHours
    {
        return new OpeningHours($this->opening_hours);
    }

    /** Null when we have no hours on file - see App\Support\OpeningHours. */
    public function isOpenAt(?CarbonInterface $moment = null): ?bool
    {
        return $this->hours()->isOpenAt($moment);
    }

    /**
     * Great-circle distance to a point, in kilometres. Null when this branch
     * has no coordinates - an organization that entered a city name but never
     * pinned a location.
     *
     * Computed in PHP rather than in SQL: the trig function syntax differs
     * between MySQL and SQLite, so a raw query would have to be written twice
     * and the two could drift. At this data volume - a few dozen branches -
     * the difference is not measurable. A much larger dataset would need a
     * real spatial index or geohash bucketing instead.
     */
    public function distanceInKmFrom(float $latitude, float $longitude): ?float
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        $earthRadiusKm = 6371;

        $latDelta = deg2rad($latitude - $this->latitude);
        $lngDelta = deg2rad($longitude - $this->longitude);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) * sin($lngDelta / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * A cross-platform directions link. iOS, Android and desktop all resolve
     * this to their own maps application rather than to a web page.
     */
    public function directionsUrl(): ?string
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return 'https://www.google.com/maps/dir/?api=1&destination='.$this->latitude.','.$this->longitude;
    }
}
