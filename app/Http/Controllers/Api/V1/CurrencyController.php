<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\CurrencyResource;
use App\Models\Currency;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CurrencyController extends ApiController
{
    /** Every currency Findex tracks, in the order they are offered. */
    public function index(): AnonymousResourceCollection
    {
        return CurrencyResource::collection(
            Currency::query()->active()->inDisplayOrder()->get()
        );
    }
}
