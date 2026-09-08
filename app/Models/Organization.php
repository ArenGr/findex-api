<?php

namespace App\Models;

use App\Enums\OrganizationType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    /** @use HasFactory<\Database\Factories\OrganizationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'type', 'website', 'logo',
        'description_hy', 'description_en', 'description_ru',
        'country_code', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => OrganizationType::class,
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function currencyRates(): HasMany
    {
        return $this->hasMany(CurrencyRate::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * All three translations, keyed by locale.
     *
     * Returned whole rather than resolved server-side: the API is not
     * locale-aware by design, so one cached response serves the Armenian page,
     * the Russian page and the mobile app alike, and the client picks.
     *
     * @return array<string, string|null>
     */
    public function descriptions(): array
    {
        return [
            'hy' => $this->description_hy,
            'en' => $this->description_en,
            'ru' => $this->description_ru,
        ];
    }
}
