<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AutoInsuranceRequest extends Model
{
    /** @use HasFactory<\Database\Factories\AutoInsuranceRequestFactory> */
    use HasFactory;

    /** The terms compulsory motor TPL is written for, in months. */
    public const CONTRACT_TERMS = [3, 6, 9, 12];

    public const OWNER_TYPES = ['individual', 'company'];

    protected $fillable = [
        'user_id', 'guest_name', 'guest_email', 'access_token', 'locale',
        'vehicle_plate', 'owner_type', 'contract_term_months',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $request) {
            $request->access_token ??= Str::random(48);
            $request->vehicle_plate = mb_strtoupper(trim($request->vehicle_plate));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(AutoInsuranceQuote::class);
    }

    public function requesterEmail(): ?string
    {
        return $this->user?->email ?? $this->guest_email;
    }
}
