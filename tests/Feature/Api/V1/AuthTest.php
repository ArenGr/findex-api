<?php

namespace Tests\Feature\Api\V1;

use App\Enums\UserRole;
use App\Mail\VerifyEmailAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-enough-passphrase';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('login:'.sha1('someone@example.com|127.0.0.1'));

        // Sanctum only starts a session for a request from a stateful origin,
        // and that is the whole browser flow.
        config()->set('sanctum.stateful', ['localhost:3000']);
        $this->withHeader('Origin', 'http://localhost:3000');
    }

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aren',
            'email' => 'someone@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    public function test_registering_creates_an_unverified_customer_and_mails_a_link(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertCreated()
            ->assertJsonPath('data.email', 'someone@example.com')
            ->assertJsonPath('data.role', 'CUSTOMER')
            ->assertJsonPath('data.email_verified', false);

        $user = User::query()->sole();
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertNotNull($user->email_verification_token);

        Mail::assertSent(VerifyEmailAddress::class);
    }

    /** The browser must never see a token; the session is the credential. */
    public function test_registering_from_a_browser_returns_no_token(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertCreated()
            ->assertJsonMissingPath('token');

        $this->assertAuthenticated();
    }

    public function test_a_device_gets_a_bearer_token_instead_of_a_session(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration(['device_name' => 'iPhone']))
            ->assertCreated();

        $token = $response->json('token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'someone@example.com');
    }

    public function test_a_short_password_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration([
            'password' => 'short', 'password_confirmation' => 'short',
        ]))->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_an_address_can_only_register_once(): void
    {
        User::factory()->create(['email' => 'someone@example.com']);

        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_logging_in_starts_a_session(): void
    {
        User::factory()->create(['email' => 'someone@example.com', 'password' => self::PASSWORD]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com',
            'password' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('data.email', 'someone@example.com');

        $this->assertAuthenticated();
    }

    /** A wrong address and a wrong password must be indistinguishable. */
    public function test_a_wrong_password_and_an_unknown_address_answer_alike(): void
    {
        User::factory()->create(['email' => 'someone@example.com', 'password' => self::PASSWORD]);

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com', 'password' => 'not-the-password',
        ])->assertStatus(422);

        RateLimiter::clear('login:'.sha1('nobody@example.com|127.0.0.1'));

        $unknown = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com', 'password' => self::PASSWORD,
        ])->assertStatus(422);

        $this->assertSame($wrongPassword->json('errors'), $unknown->json('errors'));
    }

    public function test_a_banned_account_cannot_sign_in(): void
    {
        User::factory()->banned()->create(['email' => 'someone@example.com', 'password' => self::PASSWORD]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com', 'password' => self::PASSWORD,
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_repeated_wrong_passwords_are_throttled(): void
    {
        User::factory()->create(['email' => 'someone@example.com', 'password' => self::PASSWORD]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'someone@example.com', 'password' => 'wrong',
            ])->assertStatus(422);
        }

        // The sixth is refused before the password is even checked, so the
        // right password does not get in either.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com', 'password' => self::PASSWORD,
        ])->assertStatus(422);

        $this->assertGuest();
    }

    public function test_me_needs_a_signed_in_caller(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_signing_out_ends_the_session(): void
    {
        User::factory()->create(['email' => 'someone@example.com', 'password' => self::PASSWORD]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com', 'password' => self::PASSWORD,
        ])->assertOk();

        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->forgetGuards();

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_signing_out_revokes_only_the_token_that_was_used(): void
    {
        $user = User::factory()->create();
        $keep = $user->createToken('iPad')->plainTextToken;
        $spend = $user->createToken('iPhone')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$spend)
            ->postJson('/api/v1/auth/logout')->assertOk();
        $this->forgetGuards();

        $this->assertSame(1, $user->tokens()->count());

        $this->withHeader('Authorization', 'Bearer '.$keep)
            ->getJson('/api/v1/auth/me')->assertOk();
    }
}
