<?php

namespace App\Models;

use App\Enums\RateType;
use App\Support\RateCache;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencyRate extends Model
{
    /** @use HasFactory<\Database\Factories\CurrencyRateFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id', 'currency_id', 'rate_type',
        'buy_rate', 'sell_rate', 'source_url', 'scraped_at',
    ];

    protected function casts(): array
    {
        return [
            'rate_type' => RateType::class,
            // decimal:4, not float and not a bare string. Float would make
            // 366.99999 someone's problem downstream; a bare string hands
            // through whatever the driver happened to return, which is
            // "380.0000" on MySQL and "380" on SQLite. The scale is part of
            // the published contract, so it is fixed here rather than left to
            // the database the app happens to be running on.
            'buy_rate' => 'decimal:4',
            'sell_rate' => 'decimal:4',
            'scraped_at' => 'datetime',
        ];
    }

    // Every rate write invalidates the derived views built on top of rates.
    // Kept on the model rather than in the scraper so a rate edited from an
    // organization's dashboard, or fixed by hand in tinker, invalidates too.
    protected static function booted(): void
    {
        static::saved(fn () => RateCache::invalidate());
        static::deleted(fn () => RateCache::invalidate());
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /** Only rates from organizations a visitor can actually walk into. */
    #[Scope]
    protected function fromActiveOrganizations(Builder $query): void
    {
        $query->whereHas('organization', fn (Builder $organization) => $organization->where('is_active', true));
    }
}
