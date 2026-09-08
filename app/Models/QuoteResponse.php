<?php

namespace App\Models;

use App\Enums\QuoteResponseStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class QuoteResponse extends Model
{
    /** @use HasFactory<\Database\Factories\QuoteResponseFactory> */
    use HasFactory;

    /**
     * How many options one agency may put forward.
     *
     * Enough to show a cheaper and a nicer version of the same trip; not so
     * many that one agency fills the traveller's screen and the comparison
     * stops being a comparison.
     */
    public const MAX_SUGGESTIONS = 5;

    public const CURRENCIES = ['AMD', 'USD', 'EUR', 'RUB'];

    protected $fillable = [
        'quote_request_id', 'organization_id', 'response_token', 'status',
        'viewed_at', 'responded_at', 'reminded_at',
        'reply_text', 'contact_phone', 'contact_whatsapp', 'contact_telegram',
        'contact_instagram', 'valid_until',
    ];

    protected function casts(): array
    {
        return [
            'status' => QuoteResponseStatus::class,
            'viewed_at' => 'datetime',
            'responded_at' => 'datetime',
            'reminded_at' => 'datetime',
            'valid_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $response) {
            $response->response_token ??= Str::random(48);
        });
    }

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(QuoteSuggestion::class);
    }

    /** Whether this offer can still be acted on. */
    public function isLive(): bool
    {
        return $this->status === QuoteResponseStatus::RESPONDED
            && ! $this->hasExpired();
    }

    /**
     * An offer past its own deadline.
     *
     * Not deleted and not hidden - a traveller comparing four offers should
     * see that a fifth existed and has lapsed, rather than wondering whether
     * they imagined it.
     */
    public function hasExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->isPast();
    }

    #[Scope]
    protected function answered(Builder $query): void
    {
        $query->where('status', QuoteResponseStatus::RESPONDED);
    }
}
