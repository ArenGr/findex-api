<?php

namespace App\Models;

use App\Enums\OrganizationType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    /** @use HasFactory<\Database\Factories\OrganizationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'type', 'website', 'logo',
        'description_hy', 'description_en', 'description_ru',
        'country_code', 'is_active',
        // Added with the travel marketplace: how an agency is reached, and
        // what it considers worth its time. Omitting them here meant every
        // model-level write dropped them silently, so an agency created
        // through the model was unreachable and matched nothing.
        'telegram_chat_id', 'min_lead_budget_amd', 'min_lead_party_size',
    ];

    protected function casts(): array
    {
        return [
            'type' => OrganizationType::class,
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function currencyRates(): HasMany
    {
        return $this->hasMany(CurrencyRate::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function tourismDestinations(): HasMany
    {
        return $this->hasMany(TourismDestination::class);
    }

    /**
     * Staff accounts. An organization with one can be reached through the
     * dashboard even with no Telegram connection - see TravelPartnerMatching.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Count and average rating in one pass.
     *
     * Used by every listing that ranks by rating, so it is a scope rather than
     * something each caller assembles - a directory page computing them
     * per-row is an N+1 query per organization on screen.
     */
    #[Scope]
    protected function withRatingStats(Builder $query): void
    {
        $query->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating');
    }

    /**
     * Whether this type of organization publishes currency rates at all.
     *
     * Banks and exchange offices do; travel agencies and insurers do not, and
     * asking for theirs would be a guaranteed empty section on every one of
     * their pages.
     */
    public function hasRates(): bool
    {
        return in_array($this->type, OrganizationType::withRates(), true);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * All three translations, keyed by locale.
     *
     * Returned whole rather than resolved server-side: the API is not
     * locale-aware by design, so one cached response serves the Armenian page,
     * the Russian page and the mobile app alike, and the client picks.
     *
     * @return array<string, string|null>
     */
    public function descriptions(): array
    {
        return [
            'hy' => $this->description_hy,
            'en' => $this->description_en,
            'ru' => $this->description_ru,
        ];
    }
}
