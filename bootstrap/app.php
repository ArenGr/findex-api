<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // Almost empty by design - see routes/web.php.
        web: __DIR__.'/../routes/web.php',
        // Stateless, unprefixed by locale, versioned - see routes/api.php.
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum's SPA guard: a request arriving from one of the configured
        // stateful domains (findex-front, in dev and in production) is
        // authenticated by its session cookie rather than a Bearer token, so
        // the browser never has to hold a token in JavaScript. Everything else
        // - the mobile app, partner integrations - falls through to token auth
        // on the same guard.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Nothing here renders HTML, so there is no case where an error page
        // is the right answer.
        $exceptions->shouldRenderJsonWhen(fn () => true);

        // Never flash a credential back to the caller, and never let one reach
        // the session. The two values the old application accepted but
        // deliberately never stored - a vehicle owner's ID number and the bank
        // account Sil's calculator demands - are listed here from the start so
        // the rule survives the rewrite.
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'owner_id_number',
            'market_bank_account',
        ]);

        // A route model binding that finds nothing is a 404 with a code, the
        // same shape as every other error - not Laravel's bare HTML-ish JSON.
        $exceptions->render(function (Illuminate\Database\Eloquent\ModelNotFoundException $e, Request $request) {
            return response()->json([
                'message' => 'The requested resource does not exist.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        });

        $exceptions->render(function (Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            return response()->json([
                'message' => 'No route matches this URL.',
                'code' => 'ROUTE_NOT_FOUND',
            ], 404);
        });
    })->create();
