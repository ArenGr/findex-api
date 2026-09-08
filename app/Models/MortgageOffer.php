<?php

namespace App\Models;

use App\Enums\MortgageRateType;
use App\Support\RateCache;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MortgageOffer extends Model
{
    /** @use HasFactory<\Database\Factories\MortgageOfferFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id', 'currency', 'rate_type', 'category',
        'interest_rate_min', 'interest_rate_max', 'apr_min', 'apr_max',
        'term_min_months', 'term_max_months', 'min_down_payment_percent',
        'min_amount', 'max_amount',
        'source_url', 'source_tier', 'promo_ends_at', 'scraped_at',
    ];

    protected function casts(): array
    {
        return [
            'rate_type' => MortgageRateType::class,
            'interest_rate_min' => 'decimal:2',
            'interest_rate_max' => 'decimal:2',
            'apr_min' => 'decimal:2',
            'apr_max' => 'decimal:2',
            'min_down_payment_percent' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_amount' => 'decimal:2',
            'promo_ends_at' => 'date',
            'scraped_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => RateCache::invalidate());
        static::deleted(fn () => RateCache::invalidate());
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    #[Scope]
    protected function fromActiveOrganizations(Builder $query): void
    {
        $query->whereHas('organization', fn (Builder $organization) => $organization->where('is_active', true));
    }

    /**
     * The rate this offer should be judged on, and where it came from.
     *
     * The published APR when there is one, because it folds in the fees and
     * mandatory insurance that make a headline rate misleading. The nominal
     * rate only as a fallback, and an offer ranked on it says so.
     *
     * @return array{0: ?float, 1: string}
     */
    public function effectiveRate(): array
    {
        if ($this->apr_min !== null) {
            return [(float) $this->apr_min, 'apr'];
        }

        if ($this->interest_rate_min !== null) {
            return [(float) $this->interest_rate_min, 'nominal'];
        }

        return [null, 'none'];
    }
}
