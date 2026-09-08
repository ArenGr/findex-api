<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationType;
use App\Http\Resources\Api\V1\OrganizationResource;
use App\Http\Resources\Api\V1\RateResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrganizationController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $type = OrganizationType::tryFrom((string) $request->query('type'));

        return OrganizationResource::collection(
            Organization::query()
                ->active()
                ->when($type, fn ($query) => $query->where('type', $type))
                ->orderBy('name')
                ->get()
        );
    }

    public function show(Organization $organization): JsonResponse
    {
        abort_unless($organization->is_active, 404);

        return response()->json(['data' => (new OrganizationResource($organization))->resolve()]);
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
}
