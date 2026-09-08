<?php

namespace App\Models;

use App\Enums\ArticleStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Article extends Model
{
    /** @use HasFactory<\Database\Factories\ArticleFactory> */
    use HasFactory;

    protected $fillable = [
        'writer_id', 'title', 'slug', 'language', 'excerpt', 'body',
        'featured_image', 'status', 'rejection_reason', 'reviewed_by', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ArticleStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(Writer::class);
    }

    /** The admin who approved or rejected this - null until it has been read. */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Approved articles are live immediately - there is no separate publish or
     * schedule step, so approved and published are the same state.
     *
     * A published_at in the future is still excluded, so that if a scheduling
     * step is ever added the public scope does not have to be found and fixed
     * first.
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', ArticleStatus::APPROVED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    #[Scope]
    protected function inLanguage(Builder $query, string $language): void
    {
        $query->where('language', $language);
    }

    public function featuredImageUrl(): ?string
    {
        return $this->featured_image ? Storage::disk('public')->url($this->featured_image) : null;
    }

    /**
     * A short teaser, for cards and for the meta description.
     *
     * The writer's own excerpt when they wrote one, otherwise a trimmed
     * lead-in to the body. strip_tags is belt and braces: the body is plain
     * text by design, and this makes sure a stray angle bracket cannot reach a
     * meta tag as markup even if that ever stops being true.
     */
    public function summary(): string
    {
        return $this->excerpt ?: Str::limit(strip_tags($this->body), 160);
    }

    /**
     * Roughly how long this takes to read, in minutes.
     *
     * Two hundred words a minute is the usual figure for prose, and it is only
     * ever shown as an approximation. Never zero - "0 min read" reads like a
     * bug, and the shortest article is still a minute of somebody's day.
     */
    public function readingMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($this->body)) / 200));
    }
}
