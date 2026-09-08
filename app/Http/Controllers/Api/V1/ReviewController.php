<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Requests\Api\V1\StoreReviewRequest;
use App\Http\Resources\Api\V1\ReviewResource;
use App\Models\Organization;
use App\Models\Review;
use Illuminate\Http\JsonResponse;

class ReviewController extends ApiController
{
    /**
     * Leave a review.
     * POST /api/v1/organizations/{organization}/reviews
     */
    public function store(StoreReviewRequest $request, Organization $organization): JsonResponse
    {
        abort_unless($organization->is_active, 404);

        $user = $request->user();

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            throw new DomainException(
                'EMAIL_NOT_VERIFIED',
                'Confirm your email address before leaving a review.',
                status: 403,
            );
        }

        $validated = $request->validated();
        unset($validated['company']);

        if ($user !== null) {
            $review = Review::updateOrCreate(
                ['organization_id' => $organization->id, 'user_id' => $user->id],
                collect($validated)->except('guest_name')->all(),
            );
        } else {
            $review = Review::create([
                'organization_id' => $organization->id,
                ...$validated,
            ]);
        }

        return response()->json(
            ['data' => (new ReviewResource($review->load(['user', 'branch', 'reply'])))->resolve()],
            201,
        );
    }
}
