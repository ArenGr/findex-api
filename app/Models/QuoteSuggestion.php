<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteSuggestion extends Model
{
    /** @use HasFactory<\Database\Factories\QuoteSuggestionFactory> */
    use HasFactory;

    public const FLIGHT_TYPES = ['direct', 'one_stop', 'multi_stop'];

    public const MEAL_PLANS = ['room_only', 'breakfast', 'half_board', 'full_board', 'all_inclusive'];

    public const MIN_HOTEL_STARS = 1;

    public const MAX_HOTEL_STARS = 5;

    protected $fillable = [
        'quote_response_id', 'price_amount', 'price_currency',
        'offered_hotel_name', 'hotel_stars',
        'flight_included', 'flight_type', 'flight_details',
        'meal_plan', 'transfer_included', 'insurance_included', 'inclusions',
        'promo_code', 'promo_note', 'selected_at',
    ];

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:2',
            'hotel_stars' => 'integer',
            'flight_included' => 'boolean',
            'transfer_included' => 'boolean',
            'insurance_included' => 'boolean',
            'selected_at' => 'datetime',
        ];
    }

    public function quoteResponse(): BelongsTo
    {
        return $this->belongsTo(QuoteResponse::class);
    }

    public function isSelected(): bool
    {
        return $this->selected_at !== null;
    }
}
