<?php

return [
    /*
    | How long a rate reading is kept after it stops being current.
    |
    | This bounds both the history tables and the longest window a chart can
    | offer. Twenty-four months is two full years of seasonality, which is what
    | anyone comparing "the dram this time last year" is actually asking for.
    */
    'retention_months' => env('HISTORY_RETENTION_MONTHS', 24),
];
