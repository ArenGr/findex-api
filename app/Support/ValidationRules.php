<?php

namespace App\Support;

class ValidationRules
{
    /**
     * An email rule that checks the domain actually exists, except in tests.
     *
     * The DNS check catches a typo that is syntactically fine - somebody who
     * types "gmial.com" gets told now rather than wondering why no answer ever
     * arrived. It needs a real network lookup, which every "@example.com"
     * address in a test suite would fail (example.com publishes no MX record)
     * and which CI may not have outbound access for at all.
     */
    public static function email(): string
    {
        return app()->environment('testing') ? 'email' : 'email:rfc,dns';
    }

    /**
     * A password rule set. Length over composition rules: a long passphrase
     * beats a short one with a symbol bolted on, and `uncompromised` rejects
     * anything already in a public breach corpus.
     */
    public static function password(): \Illuminate\Validation\Rules\Password
    {
        $rule = \Illuminate\Validation\Rules\Password::min(10);

        return app()->environment('testing') ? $rule : $rule->uncompromised();
    }
}
