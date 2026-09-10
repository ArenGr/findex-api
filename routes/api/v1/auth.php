<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

/*
 * One guard, two clients. A browser on a stateful origin is authenticated by
 * its session cookie; anything sending device_name gets a bearer token.
 */
Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->name('register');
    Route::post('login', [AuthController::class, 'login'])->name('login');
    Route::post('email/verify', [AuthController::class, 'verifyEmail'])->name('email.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('email/resend', [AuthController::class, 'resendVerification'])->name('email.resend');
    });
});
