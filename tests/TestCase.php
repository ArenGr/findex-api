<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Drop the resolved guards, as a real request boundary does.
     *
     * Sanctum's guard is a RequestGuard, which caches its user for the life of
     * the instance - and in a test that instance outlives the request. Without
     * this, a caller stays authenticated after signing out.
     */
    protected function forgetGuards(): void
    {
        $this->app['auth']->forgetGuards();
    }
}
