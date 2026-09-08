<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Currency extends Model
{
    /** @use HasFactory<\Database\Factories\CurrencyFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'symbol', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Resolved by code in URLs: /api/v1/rates/USD, never /rates/3. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function rates(): HasMany
    {
        return $this->hasMany(CurrencyRate::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    #[Scope]
    protected function inDisplayOrder(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('code');
    }
}
