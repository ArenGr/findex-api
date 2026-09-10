<?php

namespace App\Domain\Accounts\Services;

use App\Domain\Accounts\Notifications\VerificationMailer;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Registration
{
    public function __construct(private readonly VerificationMailer $mailer) {}

    /**
     * A new customer account, unverified.
     *
     * The account is usable straight away - verification gates the things that
     * mail somebody, not signing in - so the row and the mail are one
     * transaction and a mail failure does not lose the account.
     */
    public function register(string $name, string $email, string $password, ?string $locale = null): User
    {
        $user = DB::transaction(function () use ($name, $email, $password, $locale) {
            $user = new User;
            $user->fill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'locale' => $locale,
            ]);
            $user->role = UserRole::CUSTOMER;
            $user->save();

            return $user;
        });

        $this->mailer->send($user, $user->issueEmailVerificationToken());

        return $user;
    }
}
