<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Accounts\Notifications\VerificationMailer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** Captures the token the mailer would have sent. */
    private function capture(): object
    {
        $spy = new class implements VerificationMailer
        {
            public ?string $token = null;

            public int $sends = 0;

            public function send(User $user, string $token): void
            {
                $this->token = $token;
                $this->sends++;
            }
        };

        $this->app->instance(VerificationMailer::class, $spy);

        return $spy;
    }

    public function test_a_token_confirms_the_address_once(): void
    {
        $mailer = $this->capture();
        $user = User::factory()->unverified()->create();
        $user->issueEmailVerificationToken();
        $token = $user->issueEmailVerificationToken();

        $this->postJson('/api/v1/auth/email/verify', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);

        $this->assertNotNull($user->fresh()->email_verified_at);

        // Spending it clears it, so the link cannot be replayed.
        $this->postJson('/api/v1/auth/email/verify', ['token' => $token])
            ->assertNotFound()
            ->assertJsonPath('code', 'VERIFICATION_TOKEN_INVALID');

        $this->assertSame(0, $mailer->sends);
    }

    /** Issuing a new token must invalidate the one before it. */
    public function test_an_older_token_stops_working(): void
    {
        $user = User::factory()->unverified()->create();
        $first = $user->issueEmailVerificationToken();
        $user->issueEmailVerificationToken();

        $this->postJson('/api/v1/auth/email/verify', ['token' => $first])
            ->assertNotFound();
    }

    public function test_an_unknown_token_is_a_404(): void
    {
        $this->postJson('/api/v1/auth/email/verify', ['token' => 'nope'])
            ->assertNotFound()
            ->assertJsonPath('code', 'VERIFICATION_TOKEN_INVALID');
    }

    public function test_a_token_older_than_a_day_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $token = $user->issueEmailVerificationToken();
        $user->forceFill(['email_verification_sent_at' => now()->subHours(25)])->save();

        $this->postJson('/api/v1/auth/email/verify', ['token' => $token])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VERIFICATION_TOKEN_EXPIRED');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resending_issues_a_new_token(): void
    {
        $mailer = $this->capture();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/v1/auth/email/resend')->assertOk();

        $this->assertSame(1, $mailer->sends);
        $this->postJson('/api/v1/auth/email/verify', ['token' => $mailer->token])->assertOk();
    }

    public function test_resending_twice_in_a_minute_is_refused(): void
    {
        $this->capture();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/v1/auth/email/resend')->assertOk();
        $this->actingAs($user)->postJson('/api/v1/auth/email/resend')
            ->assertStatus(429)
            ->assertJsonPath('code', 'VERIFICATION_RESEND_TOO_SOON');
    }

    public function test_a_verified_account_is_not_mailed_again(): void
    {
        $mailer = $this->capture();

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/auth/email/resend')
            ->assertStatus(422)
            ->assertJsonPath('code', 'EMAIL_ALREADY_VERIFIED');

        $this->assertSame(0, $mailer->sends);
    }
}
