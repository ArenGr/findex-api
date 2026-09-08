<?php

use App\Enums\OrganizationType;
use App\Enums\RateType;
use Illuminate\Support\Facades\Route;

/*
 * The index. A client hitting the version root should be told what is here
 * rather than getting a 404, and the enumerations below save every consumer
 * from hard-coding a list that we own.
 */
Route::get('/', fn () => response()->json([
    'data' => [
        'name' => 'Findex API',
        'version' => 'v1',
        'documentation' => 'https://findex.am/api',
        'rate_types' => RateType::values(),
        'organization_types' => OrganizationType::values(),
    ],
]))->name('index');
