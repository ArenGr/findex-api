<?php

use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\ReviewController;
use Illuminate\Support\Facades\Route;

Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->name('organizations.show');
Route::get('/organizations/{organization}/rates', [OrganizationController::class, 'rates'])->name('organizations.rates');

// Open to guests - see ReviewController::store. Throttled rather than gated,
// because each submission is public content and the fan-out of abuse is the
// organization's reputation.
Route::post('/organizations/{organization}/reviews', [ReviewController::class, 'store'])
    ->middleware('throttle:reviews')
    ->name('organizations.reviews.store');
