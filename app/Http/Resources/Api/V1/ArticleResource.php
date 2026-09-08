<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An article as the public sees it.
 *
 * The review trail - status, who approved it, why something was rejected -
 * is deliberately absent. Only approved articles are reachable at all, so
 * status would be a constant, and the rest is editorial process that is
 * nobody's business outside the dashboard.
 *
 * @property Article $resource
 */
class ArticleResource extends JsonResource
{
    /** Whether to include the full body, or just enough for a card. */
    public function __construct(Article $resource, private readonly bool $full = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->resource->slug,
            'title' => $this->resource->title,
            'excerpt' => $this->resource->excerpt,
            'summary' => $this->resource->summary(),
            'language' => $this->resource->language,
            'featured_image_url' => $this->resource->featuredImageUrl(),
            'published_at' => $this->resource->published_at?->toIso8601String(),
            'reading_minutes' => $this->resource->readingMinutes(),

            'writer' => [
                'slug' => $this->resource->writer->slug,
                'name' => $this->resource->writer->name,
                'initials' => $this->resource->writer->initials(),
                'expertise' => $this->resource->writer->expertise,
            ],

            /*
             * Plain text, exactly as the writer typed it, paragraphs separated
             * by blank lines. Not HTML - the client renders each paragraph as
             * text, which is why an article has never been able to inject
             * markup into a page and still cannot.
             */
            ...($this->full ? [
                'body' => $this->resource->body,
                'edited_by' => $this->resource->reviewedBy?->name,
            ] : []),
        ];
    }
}
