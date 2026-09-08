<?php

use Illuminate\Support\Facades\Route;

/*
 * This application has no public website. Nuxt (findex-front) owns every page a
 * visitor sees; everything here is JSON, under routes/api.
 *
 * The only things that will ever be registered in this file are the handful of
 * endpoints that must live on the backend origin and cannot be JSON:
 *
 *   - /admin/*            the Filament panel (Blade/Livewire, staff only)
 *   - /widgets/{type}     HTML embedded on partner sites at a URL we published
 *   - OAuth callbacks     registered with Google/Apple at fixed, non-locale URLs
 *   - /telegram/webhook   a POST from Telegram, authenticated by its own header
 *
 * None of those exist yet. Adding a page here for the public site is always the
 * wrong move - it belongs in findex-front.
 */

Route::get('/', fn () => redirect('/api/v1'));
