<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutoInsuranceQuote extends Model
{
    /** @use HasFactory<\Database\Factories\AutoInsuranceQuoteFactory> */
    use HasFactory;

    public const STATUS_QUOTED = 'quoted';

    public const STATUS_DECLINED = 'declined';

    protected $fillable = [
        'auto_insurance_request_id', 'organization_id', 'status',
        'premium_amount', 'premium_currency', 'policy_term_months',
        'coverage_summary', 'notes', 'interested_at', 'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'premium_amount' => 'decimal:2',
            'interested_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function autoInsuranceRequest(): BelongsTo
    {
        return $this->belongsTo(AutoInsuranceRequest::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isQuoted(): bool
    {
        return $this->status === self::STATUS_QUOTED && $this->premium_amount !== null;
    }

    #[Scope]
    protected function quoted(Builder $query): void
    {
        $query->where('status', self::STATUS_QUOTED)->whereNotNull('premium_amount');
    }
}
