<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Minimum amounts
    |--------------------------------------------------------------------------
    |
    | What a request has to be worth before an exchange office is asked to
    | renegotiate its posted rate. Below this the transaction is not large
    | enough to be worth anybody's time, and a marketplace that sends offices
    | small requests is one they stop reading.
    |
    | In the currency's own units. A currency not listed here is not offered on
    | the form at all - which is the honest way to say "we cannot broker this"
    | rather than accepting a request nobody will answer.
    |
    | The figures below the first three are scaled to roughly the value of
    | 1000 USD rather than live-converted: the bar for "worth renegotiating
    | over" should stay recognisable, not drift with the market.
    |
    */
    'minimum_amounts' => [
        'USD' => 1000,
        'EUR' => 1000,
        'RUB' => 100000,
        'GBP' => 800,
        'CHF' => 1000,
        'GEL' => 3000,
        'AED' => 3500,
        'CNY' => 7000,
        'KZT' => 500000,
        'CAD' => 1400,
        'AUD' => 1500,
    ],

    /*
    | How long an office's rate is held for, in minutes.
    |
    | Short on purpose. The whole point is an office holding a rate against a
    | market that moves during the day, and nobody holds one overnight - a
    | request open until tomorrow is one whose answers are worthless by then.
    */
    'valid_for_minutes' => [
        '15m' => 15,
        '30m' => 30,
        '1h' => 60,
    ],

    'default_valid_for' => '1h',
];
