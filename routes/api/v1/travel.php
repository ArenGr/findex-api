<?php

use App\Http\Controllers\Api\V1\PartnerResponseController;
use App\Http\Controllers\Api\V1\TravelRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/travel/options', [TravelRequestController::class, 'options'])->name('travel.options');

/*
 * The agency's side. Registered before the traveller's request routes so
 * "respond" is never read as a request id, the same care every fixed path
 * beside a parameter needs.
 */
Route::get('/travel/respond/{token}', [PartnerResponseController::class, 'show'])->name('travel.respond.show');

Route::middleware('throttle:travel_offers')->group(function () {
    Route::post('/travel/respond/{token}', [PartnerResponseController::class, 'store'])->name('travel.respond.store');
    Route::post('/travel/respond/{token}/decline', [PartnerResponseController::class, 'decline'])->name('travel.respond.decline');
});

Route::get('/travel/requests/{quoteRequest}', [TravelRequestController::class, 'show'])->name('travel.requests.show');
Route::get('/travel/requests/{quoteRequest}/offers', [TravelRequestController::class, 'offers'])->name('travel.requests.offers');
Route::post('/travel/requests/{quoteRequest}/offers/{suggestion}/select', [TravelRequestController::class, 'select'])->name('travel.requests.select');
Route::post('/travel/requests/{quoteRequest}/close', [TravelRequestController::class, 'close'])->name('travel.requests.close');

// Open to guests, throttled rather than gated: each submission fans out to
// every matching agency, so the limit protects them as much as us.
Route::post('/travel/requests', [TravelRequestController::class, 'store'])
    ->middleware('throttle:travel_requests')
    ->name('travel.requests.store');
