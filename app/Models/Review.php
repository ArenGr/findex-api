<?php

namespace App\Models;

use App\Support\OrgRatingsCache;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Review extends Model
{
    /** @use HasFactory<\Database\Factories\ReviewFactory> */
    use HasFactory;

    protected $fillable = ['organization_id', 'user_id', 'guest_name', 'branch_id', 'rating', 'comment'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    // A rating written or removed changes every listing that ranks by rating.
    protected static function booted(): void
    {
        static::saved(fn () => OrgRatingsCache::invalidate());
        static::deleted(fn () => OrgRatingsCache::invalidate());
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reply(): HasOne
    {
        return $this->hasOne(ReviewReply::class);
    }

    /**
     * Who wrote it, as it should be shown.
     *
     * A guest supplies their own name; an account's display name comes from
     * the account. Neither is ever empty on screen - an unattributed review is
     * one nobody can weigh.
     */
    public function authorName(): string
    {
        return $this->user?->name ?: ($this->guest_name ?: 'Anonymous');
    }

    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->latest('created_at');
    }
}
