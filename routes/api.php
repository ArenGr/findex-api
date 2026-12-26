<?php

use Illuminate\Support\Facades\Route;

/*
 * Versioned from the first line rather than "v1 later".
 *
 * The public contract is deliberately its own layer: every response below is
 * built by a Resource in app/Http/Resources/Api/V1, never by handing an Eloquent
 * model to the serializer. A column rename should be a private matter, and it
 * stops being one the moment a client's integration depends on it.
 *
 * No locale segment. These are numbers and identifiers; a caller asking for USD
 * rates does not need them in Armenian. Where a value genuinely is prose - an
 * organization's description, an article body - the resource returns every
 * translation and lets the client pick, so one cached response serves all three
 * locales and the mobile app alike.
 */
Route::prefix('v1')->name('api.v1.')->group(function () {
    require __DIR__.'/api/v1/meta.php';
    require __DIR__.'/api/v1/auth.php';
    require __DIR__.'/api/v1/rates.php';
    require __DIR__.'/api/v1/organizations.php';
    require __DIR__.'/api/v1/banks.php';
    require __DIR__.'/api/v1/travel.php';
    require __DIR__.'/api/v1/exchange.php';
    require __DIR__.'/api/v1/insurance.php';
    require __DIR__.'/api/v1/content.php';
    require __DIR__.'/api/v1/navigation.php';
});
