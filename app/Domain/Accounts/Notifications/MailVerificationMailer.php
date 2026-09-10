<?php

namespace App\Domain\Accounts\Notifications;

use App\Mail\VerifyEmailAddress;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class MailVerificationMailer implements VerificationMailer
{
    public function send(User $user, string $token): void
    {
        Mail::to($user)->send(new VerifyEmailAddress($user, $this->url($user, $token)));
    }

    /** The frontend's own page, in the account's locale. */
    private function url(User $user, string $token): string
    {
        $locale = $user->locale ?: config('app.fallback_locale');

        return rtrim((string) config('app.frontend_url'), '/')
            ."/{$locale}/verify-email?token=".urlencode($token);
    }
}
