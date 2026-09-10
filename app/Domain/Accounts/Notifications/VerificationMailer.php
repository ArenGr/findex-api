<?php

namespace App\Domain\Accounts\Notifications;

use App\Models\User;

/**
 * Sending someone the link that proves they own the address.
 *
 * An interface because the frontend owns the URL: the token is minted here,
 * the page that spends it lives on another origin, and only the sender knows
 * how to compose the two.
 */
interface VerificationMailer
{
    public function send(User $user, string $token): void;
}
