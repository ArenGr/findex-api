<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TourismDestination extends Model
{
    /** @use HasFactory<\Database\Factories\TourismDestinationFactory> */
    use HasFactory;

    protected $fillable = ['organization_id', 'country_code', 'is_paused'];

    protected function casts(): array
    {
        return ['is_paused' => 'boolean'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_paused', false);
    }
}
