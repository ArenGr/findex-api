<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrganizationType;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use App\Models\Review;
use App\Models\ReviewReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_directory_lists_active_organizations(): void
    {
        Organization::factory()->create(['slug' => 'listed', 'name' => 'Listed Bank']);
        Organization::factory()->inactive()->create(['slug' => 'hidden']);

        $response = $this->getJson('/api/v1/organizations')->assertOk();

        $this->assertSame(['listed'], array_column($response->json('data'), 'slug'));
        $response->assertJsonPath('pagination.total', 1);
    }

    /**
     * A single five-star review must not outrank fifty averaging 4.8, which
     * ordering by average alone would do.
     */
    public function test_the_count_breaks_a_tie_on_the_average(): void
    {
        $lucky = Organization::factory()->create(['slug' => 'one-review', 'name' => 'A']);
        Review::factory()->rated(5)->create(['organization_id' => $lucky->id]);

        $established = Organization::factory()->create(['slug' => 'many-reviews', 'name' => 'B']);
        Review::factory()->rated(5)->count(4)->create(['organization_id' => $established->id]);

        $slugs = array_column($this->getJson('/api/v1/organizations')->json('data'), 'slug');

        $this->assertSame(['many-reviews', 'one-review'], $slugs);
    }

    public function test_an_organization_nobody_has_reviewed_reports_a_null_rating_rather_than_omitting_it(): void
    {
        Organization::factory()->create(['slug' => 'unreviewed']);

        $row = $this->getJson('/api/v1/organizations')->assertOk()->json('data.0');

        $this->assertArrayHasKey('rating', $row);
        $this->assertNull($row['rating']);
        $this->assertSame(0, $row['reviews_count']);
    }

    public function test_it_filters_by_type_and_offers_only_types_that_exist(): void
    {
        Organization::factory()->type(OrganizationType::BANK)->create(['slug' => 'a-bank']);
        Organization::factory()->type(OrganizationType::TOURISM)->create(['slug' => 'an-agency']);

        $response = $this->getJson('/api/v1/organizations?type=tourism')->assertOk();

        $this->assertSame(['an-agency'], array_column($response->json('data'), 'slug'));
        $this->assertEqualsCanonicalizing(['bank', 'tourism'], $response->json('meta.available_types'));
    }

    public function test_it_searches_by_name(): void
    {
        Organization::factory()->create(['slug' => 'ameria', 'name' => 'Ameriabank']);
        Organization::factory()->create(['slug' => 'acba', 'name' => 'ACBA Bank']);

        $response = $this->getJson('/api/v1/organizations?q=ameria')->assertOk();

        $this->assertSame(['ameria'], array_column($response->json('data'), 'slug'));
        $response->assertJsonPath('meta.query', 'ameria');
    }

    public function test_an_unknown_type_is_rejected(): void
    {
        $this->getJson('/api/v1/organizations?type=bogus')
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');
    }

    public function test_a_profile_carries_its_branches_reviews_and_rates(): void
    {
        $currency = Currency::factory()->create(['code' => 'USD', 'sort_order' => 1]);
        $organization = Organization::factory()->create(['slug' => 'full', 'name' => 'Full Bank']);

        Branch::factory()->alwaysOpen()->create(['organization_id' => $organization->id, 'name' => 'Head office']);
        CurrencyRate::factory()->quoting(362.0, 367.0)->create([
            'organization_id' => $organization->id, 'currency_id' => $currency->id,
        ]);

        $review = Review::factory()->rated(4)->create([
            'organization_id' => $organization->id, 'guest_name' => 'Aram',
        ]);
        ReviewReply::factory()->create([
            'review_id' => $review->id, 'organization_id' => $organization->id, 'body' => 'Thank you.',
        ]);

        $response = $this->getJson('/api/v1/organizations/full')->assertOk();

        // Compared numerically: json_encode drops the fraction from a whole
        // float, so an average of exactly 4 arrives as an int. Deliberate for
        // ratings - see OrganizationResource.
        $this->assertEquals(4, $response->json('data.rating'));

        $response->assertJsonPath('data.name', 'Full Bank')
            ->assertJsonPath('data.reviews_count', 1)
            ->assertJsonPath('data.branches.0.name', 'Head office')
            ->assertJsonPath('data.branches.0.is_open', true)
            ->assertJsonPath('data.reviews.0.author', 'Aram')
            ->assertJsonPath('data.reviews.0.reply.body', 'Thank you.')
            ->assertJsonPath('data.rates.groups.0.rate_type', 'cash')
            ->assertJsonPath('data.rates.groups.0.rates.0.currency.code', 'USD');
    }

    /**
     * The one fact a visitor cannot work out from a single organization's page
     * is whether its number is the country's best.
     */
    public function test_a_rate_says_whether_it_leads_the_market(): void
    {
        $currency = Currency::factory()->create(['code' => 'USD', 'sort_order' => 1]);

        $leader = Organization::factory()->create(['slug' => 'leader']);
        CurrencyRate::factory()->quoting(365.0, 370.0)->create([
            'organization_id' => $leader->id, 'currency_id' => $currency->id,
        ]);

        $laggard = Organization::factory()->create(['slug' => 'laggard']);
        CurrencyRate::factory()->quoting(360.0, 364.0)->create([
            'organization_id' => $laggard->id, 'currency_id' => $currency->id,
        ]);

        // Highest buy in the country, but not the lowest sell.
        $this->getJson('/api/v1/organizations/leader')
            ->assertJsonPath('data.rates.groups.0.rates.0.is_best_buy', true)
            ->assertJsonPath('data.rates.groups.0.rates.0.is_best_sell', false);

        // The other way round.
        $this->getJson('/api/v1/organizations/laggard')
            ->assertJsonPath('data.rates.groups.0.rates.0.is_best_buy', false)
            ->assertJsonPath('data.rates.groups.0.rates.0.is_best_sell', true);
    }

    /** Asking a travel agency for its currency rates is a guaranteed nothing. */
    public function test_a_type_that_does_not_publish_rates_reports_none(): void
    {
        Organization::factory()->type(OrganizationType::TOURISM)->create(['slug' => 'agency']);

        $this->getJson('/api/v1/organizations/agency')
            ->assertOk()
            ->assertJsonPath('data.has_rates', false)
            ->assertJsonPath('data.rates.groups', []);
    }

    /** Offering an insurer to somebody comparing bank rates is noise. */
    public function test_similar_organizations_share_the_type(): void
    {
        Organization::factory()->type(OrganizationType::TOURISM)->create(['slug' => 'agency-a']);
        Organization::factory()->type(OrganizationType::TOURISM)->create(['slug' => 'agency-b']);
        Organization::factory()->type(OrganizationType::INSURANCE)->create(['slug' => 'insurer']);

        $similar = array_column($this->getJson('/api/v1/organizations/agency-a')->json('meta.similar'), 'slug');

        $this->assertSame(['agency-b'], $similar);
    }

    /**
     * The home page's "top rated" list asks for this. Without it the list is
     * the first few rows of an unreviewed directory ordered by a null rating,
     * which is not a ranking of anything.
     */
    public function test_the_directory_can_be_limited_to_reviewed_organizations(): void
    {
        $reviewed = Organization::factory()->create(['slug' => 'reviewed']);
        Organization::factory()->create(['slug' => 'unreviewed']);
        Review::factory()->rated(4)->create(['organization_id' => $reviewed->id]);

        $response = $this->getJson('/api/v1/organizations?rated=1')->assertOk();

        $this->assertSame(['reviewed'], array_column($response->json('data'), 'slug'));
        $this->assertTrue($response->json('meta.rated'));
        $this->assertSame(1, $response->json('pagination.total'));
    }

    public function test_the_directory_lists_everyone_when_rated_is_not_asked_for(): void
    {
        Organization::factory()->create(['slug' => 'reviewed']);
        Organization::factory()->create(['slug' => 'unreviewed']);

        $response = $this->getJson('/api/v1/organizations')->assertOk();

        $this->assertCount(2, $response->json('data'));
        $this->assertFalse($response->json('meta.rated'));
    }

    public function test_an_inactive_organization_is_not_reachable(): void
    {
        Organization::factory()->inactive()->create(['slug' => 'hidden']);

        $this->getJson('/api/v1/organizations/hidden')->assertNotFound();
    }

    public function test_only_active_branches_are_published(): void
    {
        $organization = Organization::factory()->create(['slug' => 'org']);
        Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Open branch']);
        Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Closed branch', 'is_active' => false]);

        $names = array_column($this->getJson('/api/v1/organizations/org')->json('data.branches'), 'name');

        $this->assertSame(['Open branch'], $names);
    }
}
