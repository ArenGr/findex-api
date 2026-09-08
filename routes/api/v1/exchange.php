<?php

use App\Http\Controllers\Api\V1\ExchangeOfficeController;
use App\Http\Controllers\Api\V1\ExchangeQuoteController;
use Illuminate\Support\Facades\Route;

Route::get('/exchange/options', [ExchangeQuoteController::class, 'options'])->name('exchange.options');

// The office's side, before the {exchangeQuoteRequest} parameter below.
Route::get('/exchange/respond/{token}', [ExchangeOfficeController::class, 'show'])->name('exchange.respond.show');

Route::middleware('throttle:exchange_offers')->group(function () {
    Route::post('/exchange/respond/{token}', [ExchangeOfficeController::class, 'store'])->name('exchange.respond.store');
    Route::post('/exchange/respond/{token}/decline', [ExchangeOfficeController::class, 'decline'])->name('exchange.respond.decline');
    Route::post('/exchange/respond/{token}/outcome', [ExchangeOfficeController::class, 'outcome'])->name('exchange.respond.outcome');
});

Route::get('/exchange/requests/{exchangeQuoteRequest}', [ExchangeQuoteController::class, 'show'])->name('exchange.requests.show');
Route::post('/exchange/requests/{exchangeQuoteRequest}/offers/{response}/accept', [ExchangeQuoteController::class, 'accept'])->name('exchange.requests.accept');
Route::post('/exchange/requests/{exchangeQuoteRequest}/cancel', [ExchangeQuoteController::class, 'cancel'])->name('exchange.requests.cancel');

Route::post('/exchange/requests', [ExchangeQuoteController::class, 'store'])
    ->middleware('throttle:exchange_requests')
    ->name('exchange.requests.store');
