<?php

namespace App\Models;

use App\Enums\ExchangeOutcome;
use App\Enums\ExchangeResponseStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ExchangeQuoteResponse extends Model
{
    /** @use HasFactory<\Database\Factories\ExchangeQuoteResponseFactory> */
    use HasFactory;

    protected $fillable = [
        'exchange_quote_request_id', 'organization_id', 'response_token',
        'offer_letter', 'status', 'posted_rate', 'offered_rate', 'reply_text',
        'responded_at', 'accepted_at', 'reminded_at', 'outcome', 'outcome_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExchangeResponseStatus::class,
            'outcome' => ExchangeOutcome::class,
            'posted_rate' => 'decimal:4',
            'offered_rate' => 'decimal:4',
            'responded_at' => 'datetime',
            'accepted_at' => 'datetime',
            'reminded_at' => 'datetime',
            'outcome_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $response) {
            $response->response_token ??= Str::random(48);
        });
    }

    public function exchangeQuoteRequest(): BelongsTo
    {
        return $this->belongsTo(ExchangeQuoteRequest::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hasQuoted(): bool
    {
        return in_array($this->status, [
            ExchangeResponseStatus::RESPONDED,
            ExchangeResponseStatus::ACCEPTED,
        ], true);
    }

    public function isAccepted(): bool
    {
        return $this->status === ExchangeResponseStatus::ACCEPTED;
    }

    /**
     * How much better than the office's own board this is, in dram per unit.
     *
     * The number the requester is actually comparing. Null when the office
     * did not say what it had posted - an improvement nobody can check
     * against a baseline is a claim, not a figure.
     */
    public function improvement(): ?float
    {
        if ($this->posted_rate === null || $this->offered_rate === null) {
            return null;
        }

        $difference = (float) $this->offered_rate - (float) $this->posted_rate;

        // Selling: a higher offer is better. Buying: a lower one is.
        return $this->exchangeQuoteRequest->isSelling() ? $difference : -$difference;
    }
}
