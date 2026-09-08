<?php

namespace Tests\Feature\Api\V1;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['slug' => 'a-bank']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'rating' => 5,
            'comment' => 'Fast service and the rate matched what was posted online.',
            'guest_name' => 'Aram',
        ], $overrides);
    }

    /**
     * Open to guests on purpose: most people who have just stood at a counter
     * do not have an account and will not make one to say the queue was long.
     */
    public function test_a_guest_can_leave_a_review(): void
    {
        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.author', 'Aram')
            ->assertJsonPath('data.rating', 5);

        $this->assertDatabaseHas('reviews', [
            'organization_id' => $this->organization->id,
            'user_id' => null,
            'guest_name' => 'Aram',
        ]);
    }

    public function test_a_guest_must_give_a_name(): void
    {
        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['guest_name' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('guest_name');
    }

    /** A guest has no account to deduplicate against, so each one stands. */
    public function test_two_guests_can_both_review_the_same_organization(): void
    {
        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['guest_name' => 'Aram']))->assertCreated();
        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['guest_name' => 'Ani']))->assertCreated();

        $this->assertSame(2, Review::count());
    }

    public function test_a_signed_in_account_gets_one_review_that_resubmitting_updates(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['rating' => 2]))
            ->assertCreated();

        $this->actingAs($user)
            ->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['rating' => 5]))
            ->assertCreated();

        $this->assertSame(1, Review::count());
        $this->assertSame(5, Review::first()->rating);
    }

    /**
     * A review is public content attributed to an account, so the account has
     * to have confirmed it owns its own address first. Guests are unaffected -
     * there is nothing to confirm.
     */
    public function test_an_unverified_account_cannot_publish_under_its_name(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->actingAs($user)
            ->postJson('/api/v1/organizations/a-bank/reviews', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');

        $this->assertSame(0, Review::count());
    }

    public function test_the_rating_must_be_between_one_and_five(): void
    {
        foreach ([0, 6, -1, 99] as $rating) {
            $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['rating' => $rating]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('rating');
        }
    }

    /** A review is meant to tell somebody something; "ok" is a rating. */
    public function test_a_comment_has_to_say_something(): void
    {
        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['comment' => 'ok']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('comment');
    }

    /** A bot filling every field it can see trips this. */
    public function test_the_honeypot_rejects_a_filled_hidden_field(): void
    {
        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['company' => 'Acme']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('company');

        $this->assertSame(0, Review::count());
    }

    public function test_a_review_can_name_a_branch_of_that_organization(): void
    {
        $branch = Branch::factory()->create([
            'organization_id' => $this->organization->id, 'name' => 'Head office',
        ]);

        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['branch_id' => $branch->id]))
            ->assertCreated()
            ->assertJsonPath('data.branch', 'Head office');
    }

    /** Without the scope, a review of one bank could name another's office. */
    public function test_a_review_cannot_name_another_organizations_branch(): void
    {
        $elsewhere = Branch::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
        ]);

        $this->postJson('/api/v1/organizations/a-bank/reviews', $this->payload(['branch_id' => $elsewhere->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('branch_id');
    }

    public function test_an_inactive_organization_cannot_be_reviewed(): void
    {
        Organization::factory()->inactive()->create(['slug' => 'hidden']);

        $this->postJson('/api/v1/organizations/hidden/reviews', $this->payload())->assertNotFound();
    }

    /** The response never says whether the author has an account here. */
    public function test_the_published_review_exposes_only_a_display_name(): void
    {
        $user = User::factory()->create(['name' => 'Aram Petrosyan', 'email_verified_at' => now()]);

        $review = $this->actingAs($user)
            ->postJson('/api/v1/organizations/a-bank/reviews', $this->payload())
            ->assertCreated()
            ->json('data');

        $this->assertSame([
            'id', 'author', 'rating', 'comment', 'branch', 'created_at', 'reply',
        ], array_keys($review));

        $this->assertSame('Aram Petrosyan', $review['author']);
        $this->assertArrayNotHasKey('user_id', $review);
        $this->assertArrayNotHasKey('email', $review);
    }
}
