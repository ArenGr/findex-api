<?php

namespace App\Models;

use App\Enums\RateType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencyRateHistory extends Model
{
    /** @use HasFactory<\Database\Factories\CurrencyRateHistoryFactory> */
    use HasFactory, Prunable;

    protected $table = 'currency_rate_history';

    protected $fillable = [
        'organization_id', 'currency_id', 'rate_type',
        'buy_rate', 'sell_rate', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'rate_type' => RateType::class,
            // Same reasoning as CurrencyRate - see the note there.
            'buy_rate' => 'decimal:4',
            'sell_rate' => 'decimal:4',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * How far back charts can go, and therefore how much of this we keep.
     * A retention period is a policy decision, so it lives in config where it
     * can change without a deploy.
     */
    public function prunable(): \Illuminate\Database\Eloquent\Builder
    {
        return static::where(
            'recorded_at',
            '<',
            now()->subMonths(config('history.retention_months')),
        );
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
