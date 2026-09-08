<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ResourceNotFound;
use App\Http\Resources\Api\V1\ArticleResource;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArticleController extends ApiController
{
    private const PER_PAGE = 12;

    /**
     * Published articles, newest first.
     *
     * GET /api/v1/articles?language=hy
     *
     * An article is written in one language and is not translated, so the
     * language filter is the one that matters here - a reader of the Armenian
     * site has no use for an English piece they cannot read.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'language' => ['sometimes', 'nullable', 'string', 'size:2'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $articles = Article::query()
            ->published()
            ->with('writer')
            ->when($validated['language'] ?? null, fn ($query, $language) => $query->inLanguage($language))
            ->latest('published_at')
            ->paginate($validated['limit'] ?? self::PER_PAGE);

        return response()->json([
            'data' => collect($articles->items())
                ->map(fn (Article $article) => (new ArticleResource($article))->resolve())
                ->all(),
            'meta' => [
                'language' => $validated['language'] ?? null,
                // The languages that actually have something published, so a
                // client never offers a filter that leads to an empty page.
                'available_languages' => Article::query()->published()
                    ->distinct()->pluck('language')->sort()->values()->all(),
            ],
            'pagination' => [
                'page' => $articles->currentPage(),
                'per_page' => $articles->perPage(),
                'total' => $articles->total(),
                'last_page' => $articles->lastPage(),
            ],
        ]);
    }

    /**
     * One article, with a few others worth reading next.
     *
     * A draft, a submission awaiting review, or a rejected piece is a 404 -
     * the scope is applied before the slug lookup rather than after, so an
     * unpublished slug is indistinguishable from one that does not exist.
     */
    public function show(string $slug): JsonResponse
    {
        $article = Article::query()
            ->published()
            ->with(['writer', 'reviewedBy'])
            ->where('slug', $slug)
            ->first();

        if ($article === null) {
            throw new ResourceNotFound('ARTICLE_NOT_FOUND', "No published article at [{$slug}].");
        }

        // Same language only. Following a link from an Armenian article to an
        // English one is a dead end for most readers.
        $related = Article::query()
            ->published()
            ->with('writer')
            ->inLanguage($article->language)
            ->whereKeyNot($article->id)
            ->latest('published_at')
            ->limit(3)
            ->get();

        return response()->json([
            'data' => (new ArticleResource($article, full: true))->resolve(),
            'meta' => [
                'related' => $related
                    ->map(fn (Article $item) => (new ArticleResource($item))->resolve())
                    ->all(),
            ],
        ]);
    }
}
