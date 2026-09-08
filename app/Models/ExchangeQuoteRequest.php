<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExchangeQuoteRequest extends Model
{
    /** @use HasFactory<\Database\Factories\ExchangeQuoteRequestFactory> */
    use HasFactory;

    /** Which side of the board the requester is on. */
    public const SELLING_FOREIGN = 'buy_rate';

    public const BUYING_FOREIGN = 'sell_rate';

    public const RATE_FIELDS = [self::SELLING_FOREIGN, self::BUYING_FOREIGN];

    protected $fillable = [
        'public_code', 'access_token', 'user_id', 'guest_email', 'locale',
        'currency_id', 'amount', 'rate_field', 'preferred_city', 'notes', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $request) {
            $request->access_token ??= Str::random(48);
            $request->public_code ??= self::mintCode();
        });
    }

    /**
     * A code somebody can read off a phone at a counter.
     *
     * Upper case, no vowels and no characters that look like another in a
     * hurry - no O against 0, no I against 1 - because this gets read aloud
     * across a desk, not copied and pasted.
     */
    private static function mintCode(): string
    {
        $alphabet = 'BCDFGHJKLMNPQRSTVWXYZ23456789';

        do {
            $code = 'EX-'.collect(range(1, 6))
                ->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])
                ->implode('');
        } while (static::where('public_code', $code)->exists());

        return $code;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(ExchangeQuoteResponse::class);
    }

    public function isOpen(): bool
    {
        return $this->expires_at->isFuture()
            && ! $this->responses()->where('status', \App\Enums\ExchangeResponseStatus::ACCEPTED)->exists();
    }

    /** True when the requester is selling foreign currency for dram. */
    public function isSelling(): bool
    {
        return $this->rate_field === self::SELLING_FOREIGN;
    }

    /**
     * A better rate means a higher number when selling and a lower one when
     * buying - the same asymmetry the rate board turns on, and the reason
     * "best offer" cannot be a plain max().
     */
    public function betterOf(?float $a, ?float $b): ?float
    {
        if ($a === null) {
            return $b;
        }

        if ($b === null) {
            return $a;
        }

        return $this->isSelling() ? max($a, $b) : min($a, $b);
    }

    public function requesterEmail(): ?string
    {
        return $this->user?->email ?? $this->guest_email;
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }
}
