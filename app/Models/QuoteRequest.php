<?php

namespace App\Models;

use App\Domain\Travel\Data\TripPreferences;
use App\Enums\QuoteRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class QuoteRequest extends Model
{
    /** @use HasFactory<\Database\Factories\QuoteRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'guest_name', 'guest_email', 'locale',
        'departure_location', 'destination_country', 'destination_countries',
        'open_to_suggestions', 'hotel_name',
        'check_in', 'check_out', 'date_flexibility',
        'adults', 'children', 'child_ages',
        'flight_preference', 'hotel_preference', 'meal_preference',
        'priorities', 'insurance',
        'budget_min_amd', 'budget_max_amd', 'budget_currency',
        'notes', 'status', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => QuoteRequestStatus::class,
            'destination_countries' => 'array',
            'child_ages' => 'array',
            'priorities' => 'array',
            'open_to_suggestions' => 'boolean',
            'insurance' => 'boolean',
            'check_in' => 'date',
            'check_out' => 'date',
            'expires_at' => 'datetime',
            'review_prompted_at' => 'datetime',
            'budget_min_amd' => 'decimal:2',
            'budget_max_amd' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $request) {
            $request->access_token ??= Str::random(48);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(QuoteResponse::class);
    }

    /**
     * Every destination named, as a list.
     *
     * The single column holds the first for indexing and partner matching; the
     * JSON column holds them all. Reading goes through here so no caller has
     * to know that.
     *
     * @return array<int, string>
     */
    public function destinations(): array
    {
        return array_values($this->destination_countries ?? array_filter([$this->destination_country]));
    }

    /** @param array<int, string> $countries */
    public function setDestinations(array $countries): void
    {
        $countries = array_values(array_unique(array_filter($countries)));

        $this->destination_countries = $countries;
        $this->destination_country = $countries[0] ?? null;
    }

    public function requesterEmail(): ?string
    {
        return $this->user?->email ?? $this->guest_email;
    }

    public function requesterName(): ?string
    {
        return $this->user?->name ?? $this->guest_name;
    }

    public function partySize(): int
    {
        return $this->adults + $this->children;
    }

    public function nights(): int
    {
        return (int) $this->check_in->diffInDays($this->check_out);
    }

    /**
     * The ceiling a partner's lead filter is checked against.
     *
     * A stated maximum is the ceiling. A stated minimum with no maximum is
     * open-ended, which is not the same as saying nothing at all - so it
     * reports the minimum rather than null, and a partner with a floor below
     * it still qualifies. Collapsing that to null would treat a generous
     * open-ended budget as no information.
     */
    public function matchingBudgetCeiling(): ?float
    {
        if ($this->budget_max_amd !== null) {
            return (float) $this->budget_max_amd;
        }

        return $this->budget_min_amd === null ? null : (float) $this->budget_min_amd;
    }

    public function isOpen(): bool
    {
        return $this->status === QuoteRequestStatus::SUBMITTED
            && $this->expires_at->isFuture();
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', QuoteRequestStatus::SUBMITTED)
            ->where('expires_at', '>', now());
    }

    /** @return array<string, mixed> */
    public function preferencesSummary(): array
    {
        return [
            'flight' => $this->flight_preference ?? TripPreferences::FLIGHT_FLEXIBLE,
            'hotel' => $this->hotel_preference ?? TripPreferences::HOTEL_ANY,
            'meals' => $this->meal_preference ?? TripPreferences::MEAL_ANY,
            'priorities' => $this->priorities ?? [],
            'insurance' => $this->insurance,
        ];
    }
}
