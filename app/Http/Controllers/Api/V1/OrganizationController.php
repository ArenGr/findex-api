<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Organizations\Services\OrganizationComparison;
use App\Domain\Organizations\Services\OrganizationRates;
use App\Enums\OrganizationType;
use App\Http\Resources\Api\V1\BranchResource;
use App\Http\Resources\Api\V1\OrganizationResource;
use App\Http\Resources\Api\V1\RateResource;
use App\Http\Resources\Api\V1\ReviewResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends ApiController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly OrganizationRates $rates,
        private readonly OrganizationComparison $comparison,
    ) {}

    /**
     * The public directory.
     * GET /api/v1/organizations?type=bank&q=ameria
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', OrganizationType::values())],
            'q' => ['sometimes', 'nullable', 'string', 'max:60'],
            'rated' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim((string) ($validated['q'] ?? ''));

        $organizations = Organization::query()
            ->active()
            ->withRatingStats()
            ->when($validated['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            /*
             * `rated` asks for organizations somebody has actually reviewed.
             * Without it a "top rated" list is just the first few rows of an
             * unreviewed directory, ordered by a null rating.
             *
             * whereHas(), not having('reviews_count', '>', 0): reviews_count is
             * a withCount() subquery alias rather than a real GROUP BY
             * aggregate, and MySQL's relaxed SQL mode is the only reason HAVING
             * against it ever worked - SQLite rejects it outright. whereHas()
             * compiles to a portable WHERE EXISTS and needs no such leniency.
             */
            ->when($validated['rated'] ?? false, fn ($query) => $query->whereHas('reviews'))
            ->orderByDesc('reviews_avg_rating')
            ->orderByDesc('reviews_count')
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? self::PER_PAGE);

        return response()->json([
            'data' => OrganizationResource::collection($organizations->items())->resolve(),
            'meta' => [
                'type' => $validated['type'] ?? null,
                'query' => $search === '' ? null : $search,
                'rated' => (bool) ($validated['rated'] ?? false),
                // Built from real rows, so a type nobody is listed under is
                // never offered as a filter.
                'available_types' => Organization::query()->active()
                    ->distinct()->pluck('type')
                    ->map(fn ($type) => $type instanceof \BackedEnum ? $type->value : (string) $type)
                    ->values()->all(),
            ],
            'pagination' => [
                'page' => $organizations->currentPage(),
                'per_page' => $organizations->perPage(),
                'total' => $organizations->total(),
                'last_page' => $organizations->lastPage(),
            ],
        ]);
    }

    /**
     * Two or three organizations side by side.
     *
     * GET /api/v1/organizations/compare?slugs=acba,ameria
     *
     * The shortlist itself lives in the visitor's browser - it is their
     * scratch list, it has to survive a guest navigating between the directory
     * and an organization page, and it is nobody else's business. This endpoint
     * only resolves whatever they hand it.
     */
    public function compare(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slugs' => ['required', 'string', 'max:255'],
        ]);

        $slugs = array_map('trim', explode(',', $validated['slugs']));
        $comparison = $this->comparison->build($slugs);

        $resolved = $comparison['organizations']->pluck('slug')->all();
        $codes = array_column($comparison['currencies'], 'code');

        return response()->json([
            'data' => [
                'organizations' => OrganizationResource::collection($comparison['organizations'])->resolve(),
                'currencies' => $comparison['currencies'],
                'rates' => $comparison['rates'],
                // Which column wins each row, among the ones being compared.
                'leaders' => $this->comparison->leaders($comparison['rates'], $resolved, $codes),
            ],
            'meta' => [
                'requested' => $slugs,
                // A slug that no longer resolves - a bookmarked comparison of
                // an organization since deactivated - is reported rather than
                // silently dropped, so the page can say so.
                'missing' => array_values(array_diff($slugs, $resolved)),
                'max' => OrganizationComparison::MAX_ORGANIZATIONS,
            ],
        ]);
    }

    /**
     * One organization's page.
     */
    public function show(Organization $organization): JsonResponse
    {
        abort_unless($organization->is_active, 404);

        $organization->loadCount('reviews')->loadAvg('reviews as reviews_avg_rating', 'rating');
        $organization->load([
            'branches' => fn ($query) => $query->active()->orderBy('city')->orderBy('name'),
            'reviews' => fn ($query) => $query->newestFirst()->with(['user', 'branch', 'reply'])->limit(20),
        ]);

        return response()->json([
            'data' => [
                ...(new OrganizationResource($organization))->resolve(),
                'branches' => BranchResource::collection($organization->branches)->resolve(),
                'reviews' => ReviewResource::collection($organization->reviews)->resolve(),
                'rates' => $organization->hasRates()
                    ? $this->rates->build($organization)
                    : ['groups' => [], 'currencies' => 0, 'updated_at' => null],
            ],
            'meta' => [
                'similar' => OrganizationResource::collection($this->similar($organization))->resolve(),
            ],
        ]);
    }

    public function rates(Organization $organization): JsonResponse
    {
        abort_unless($organization->is_active, 404);

        $rates = $organization->currencyRates()
            ->with(['organization', 'currency'])
            ->get()
            ->sortBy([
                fn ($a, $b) => $a->currency->sort_order <=> $b->currency->sort_order,
                fn ($a, $b) => $a->rate_type->value <=> $b->rate_type->value,
            ])
            ->values();

        return response()->json([
            'data' => RateResource::collection($rates)->resolve(),
            'meta' => ['organization' => $organization->slug, 'count' => $rates->count()],
        ]);
    }

    /**
     * Where to go next when this organization is not the answer.
     *
     * @return \Illuminate\Support\Collection<int, Organization>
     */
    private function similar(Organization $organization)
    {
        return Organization::query()
            ->active()
            ->where('type', $organization->type)
            ->whereKeyNot($organization->id)
            ->withRatingStats()
            ->when($organization->hasRates(), fn ($query) => $query->whereHas('currencyRates'))
            ->orderByDesc('reviews_avg_rating')
            ->orderBy('name')
            ->limit(3)
            ->get();
    }
}
