<?php

use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\MarketController;
use App\Http\Controllers\Api\V1\RateController;
use Illuminate\Support\Facades\Route;

Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');

Route::get('/rates', [RateController::class, 'index'])->name('rates.index');

// Registered before /rates/{code} so these fixed paths are never swallowed by
// the parameter and read as currency codes.
Route::get('/rates/best', [MarketController::class, 'best'])->name('rates.best');
Route::get('/rates/average', [MarketController::class, 'average'])->name('rates.average');
Route::get('/rates/history', [MarketController::class, 'history'])->name('rates.history');

// Constrained to three letters so it cannot become a catch-all for anything
// else added under /rates later.
Route::get('/rates/{code}', [RateController::class, 'show'])
    ->where('code', '[A-Za-z]{3}')
    ->name('rates.show');
