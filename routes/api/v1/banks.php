<?php

use App\Http\Controllers\Api\V1\BankProductController;
use App\Http\Controllers\Api\V1\MortgageController;
use Illuminate\Support\Facades\Route;

Route::get('/banks/categories', [BankProductController::class, 'categories'])->name('banks.categories');

// Registered before /mortgages so the fixed path is not read as a parameter,
// the same care the rate routes need.
Route::get('/mortgages/market', [MortgageController::class, 'market'])->name('mortgages.market');
Route::get('/mortgages', [MortgageController::class, 'index'])->name('mortgages.index');
