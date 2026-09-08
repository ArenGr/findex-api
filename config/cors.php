<?php

return [
    /*
    | Only /api/* and Sanctum's CSRF cookie endpoint. Nothing else on this host
    | is meant to be reached from a browser on another origin.
    */
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    /*
    | The Nuxt origins, and nothing else. A wildcard here would be incompatible
    | with supports_credentials below anyway - the browser refuses the pair -
    | but the real reason to enumerate them is that this is the list of who is
    | allowed to act as a logged-in Findex user from a browser.
    */
    'allowed_origins' => array_filter(explode(',', (string) env(
        'CORS_ALLOWED_ORIGINS',
        'http://localhost:3000,http://127.0.0.1:3000'
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    /*
    | Required for Sanctum's cookie mode: the session cookie only travels on a
    | cross-origin request if both sides opt in.
    */
    'supports_credentials' => true,
];
