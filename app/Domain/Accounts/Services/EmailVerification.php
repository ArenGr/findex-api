<?php

namespace App\Domain\Accounts\Services;

use App\Domain\Accounts\Notifications\VerificationMailer;
use App\Exceptions\DomainException;
use App\Models\User;

class EmailVerification
{
    /** Long enough to survive a mail queue and a night's sleep. */
    private const TTL_HOURS = 24;

    /** One send per this many seconds, per account. */
    private const RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(private readonly VerificationMailer $mailer) {}

    /** Spend a token. Only its sha256 is stored, so the column is safe to index. */
    public function verify(string $token): User
    {
        $user = User::query()
            ->where('email_verification_token', hash('sha256', $token))
            ->first();

        if ($user === null) {
            throw new DomainException('VERIFICATION_TOKEN_INVALID', 'This confirmation link is not valid.', 404);
        }

        if ($user->email_verification_sent_at?->addHours(self::TTL_HOURS)->isPast()) {
            throw new DomainException('VERIFICATION_TOKEN_EXPIRED', 'This confirmation link has expired. Ask for a new one.');
        }

        // Clearing the token is what makes the link single-use.
        $user->forceFill([
            'email_verified_at' => $user->email_verified_at ?? now(),
            'email_verification_token' => null,
        ])->save();

        return $user;
    }

    public function resend(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            throw new DomainException('EMAIL_ALREADY_VERIFIED', 'This address is already confirmed.');
        }

        if ($user->email_verification_sent_at?->addSeconds(self::RESEND_COOLDOWN_SECONDS)->isFuture()) {
            throw new DomainException('VERIFICATION_RESEND_TOO_SOON', 'A confirmation email was just sent. Check your inbox.', 429);
        }

        $this->mailer->send($user, $user->issueEmailVerificationToken());
    }
}
