<?php

use App\Http\Controllers\Api\V1\AutoInsuranceController;
use Illuminate\Support\Facades\Route;

Route::get('/insurance/auto/options', [AutoInsuranceController::class, 'options'])->name('insurance.auto.options');

Route::get('/insurance/auto/{autoInsuranceRequest}', [AutoInsuranceController::class, 'show'])
    ->name('insurance.auto.show');

Route::post('/insurance/auto/{autoInsuranceRequest}/quotes/{quote}/interested', [AutoInsuranceController::class, 'markInterested'])
    ->name('insurance.auto.interested');

Route::post('/insurance/auto', [AutoInsuranceController::class, 'store'])
    ->middleware('throttle:insurance_quotes')
    ->name('insurance.auto.store');
