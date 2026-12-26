<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NavigationResource;
use App\Http\Services\Api\V1\Navigation\NavigationService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NavigationController extends Controller
{
    public function index(
        NavigationService $navigationService
    ): AnonymousResourceCollection {
        return NavigationResource::collection(
            $navigationService->getNavigation()
        );
    }
}
