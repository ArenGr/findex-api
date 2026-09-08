<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\FeatureToggle;
use Illuminate\Http\JsonResponse;

class BankProductController extends ApiController
{
    /**
     * Every bank product page the site can render, in menu order.
     *
     * Whether a given one is visible is a runtime decision - staff switch it
     * on when the page is ready to show - so a slug listed here without an
     * enabled toggle simply stays off. That makes adding one safe.
     */
    public const CATEGORIES = [
        'mortgages',
        'personal-loans',
        'banking',
        'credit-cards',
        'business-loans',
        'investing',
        'student-loans',
    ];

    /**
     * The categories currently switched on.
     *
     * GET /api/v1/banks/categories
     *
     * Published as data rather than hard-coded in the frontend so the nav, the
     * hub and the routing all agree, and so switching one on does not need a
     * deploy of the frontend.
     */
    public function categories(): JsonResponse
    {
        $enabled = array_values(array_intersect(self::CATEGORIES, FeatureToggle::enabledKeys()));

        return response()->json([
            'data' => array_map(fn (string $slug) => [
                'slug' => $slug,
                // Which ones have a real feature behind them rather than a
                // placeholder page. Only mortgages does, so far.
                'has_data' => $slug === 'mortgages',
            ], $enabled),
            'meta' => ['known' => self::CATEGORIES],
        ]);
    }
}
