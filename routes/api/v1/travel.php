<?php

use App\Http\Controllers\Api\V1\TravelRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/travel/options', [TravelRequestController::class, 'options'])->name('travel.options');

Route::get('/travel/requests/{quoteRequest}', [TravelRequestController::class, 'show'])
    ->name('travel.requests.show');

// Open to guests, throttled rather than gated: each submission fans out to
// every matching agency, so the limit protects them as much as us.
Route::post('/travel/requests', [TravelRequestController::class, 'store'])
    ->middleware('throttle:travel_requests')
    ->name('travel.requests.store');
