<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\User;
use App\Models\Writer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_published_articles_newest_first(): void
    {
        Article::factory()->published()->create(['slug' => 'older', 'published_at' => now()->subDays(5)]);
        Article::factory()->published()->create(['slug' => 'newer', 'published_at' => now()->subDay()]);

        $slugs = array_column($this->getJson('/api/v1/articles')->assertOk()->json('data'), 'slug');

        $this->assertSame(['newer', 'older'], $slugs);
    }

    /**
     * Only approved articles exist as far as the public is concerned. A draft
     * that leaked would be somebody's unfinished work published under their
     * name without their say-so.
     */
    public function test_nothing_unapproved_is_ever_listed(): void
    {
        foreach ([ArticleStatus::DRAFT, ArticleStatus::SUBMITTED, ArticleStatus::REJECTED] as $status) {
            Article::factory()->status($status)->create(['published_at' => now()->subDay()]);
        }

        $this->getJson('/api/v1/articles')->assertOk()->assertJsonPath('data', []);
    }

    public function test_an_unpublished_slug_is_indistinguishable_from_one_that_does_not_exist(): void
    {
        Article::factory()->status(ArticleStatus::SUBMITTED)->create(['slug' => 'awaiting-review']);

        $this->getJson('/api/v1/articles/awaiting-review')
            ->assertNotFound()
            ->assertJsonPath('code', 'ARTICLE_NOT_FOUND');

        $this->getJson('/api/v1/articles/never-existed')
            ->assertNotFound()
            ->assertJsonPath('code', 'ARTICLE_NOT_FOUND');
    }

    /**
     * Approved with no publication date is not live. Guards the case where a
     * scheduling step is added later and this scope is not revisited.
     */
    public function test_an_approved_article_with_no_publication_date_is_not_live(): void
    {
        Article::factory()->status(ArticleStatus::APPROVED)->create(['slug' => 'undated', 'published_at' => null]);
        Article::factory()->status(ArticleStatus::APPROVED)->create(['slug' => 'future', 'published_at' => now()->addWeek()]);

        $this->getJson('/api/v1/articles')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/v1/articles/undated')->assertNotFound();
        $this->getJson('/api/v1/articles/future')->assertNotFound();
    }

    public function test_it_filters_by_language_and_reports_which_have_anything(): void
    {
        Article::factory()->published()->inLanguage('hy')->create(['slug' => 'armenian']);
        Article::factory()->published()->inLanguage('en')->create(['slug' => 'english']);

        $response = $this->getJson('/api/v1/articles?language=en')->assertOk();

        $this->assertSame(['english'], array_column($response->json('data'), 'slug'));
        $this->assertSame(['en', 'hy'], $response->json('meta.available_languages'));
    }

    public function test_an_article_carries_its_body_and_byline(): void
    {
        $writer = Writer::factory()->create(['name' => 'Aram Petrosyan', 'slug' => 'aram']);
        $editor = User::factory()->create(['name' => 'The Editor']);

        Article::factory()->published()->create([
            'slug' => 'the-piece',
            'title' => 'How to read a rate board',
            'writer_id' => $writer->id,
            'reviewed_by' => $editor->id,
            'body' => "First paragraph.\n\nSecond paragraph.",
            'excerpt' => 'A short teaser.',
        ]);

        $this->getJson('/api/v1/articles/the-piece')
            ->assertOk()
            ->assertJsonPath('data.title', 'How to read a rate board')
            ->assertJsonPath('data.body', "First paragraph.\n\nSecond paragraph.")
            ->assertJsonPath('data.writer.name', 'Aram Petrosyan')
            ->assertJsonPath('data.writer.initials', 'AP')
            ->assertJsonPath('data.edited_by', 'The Editor')
            ->assertJsonPath('data.summary', 'A short teaser.');
    }

    /** The review trail is editorial process, not public information. */
    public function test_the_response_never_carries_the_review_trail(): void
    {
        Article::factory()->published()->create([
            'slug' => 'a-piece',
            'rejection_reason' => 'Needed more sources.',
        ]);

        $article = $this->getJson('/api/v1/articles/a-piece')->assertOk()->json('data');

        $this->assertSame([
            'slug', 'title', 'excerpt', 'summary', 'language', 'featured_image_url',
            'published_at', 'reading_minutes', 'writer', 'body', 'edited_by',
        ], array_keys($article));

        $this->assertArrayNotHasKey('status', $article);
        $this->assertArrayNotHasKey('rejection_reason', $article);
        $this->assertArrayNotHasKey('writer_id', $article);
    }

    /** A card does not need the whole article, and a list of them needs it less. */
    public function test_the_listing_leaves_the_body_out(): void
    {
        Article::factory()->published()->create(['slug' => 'a-piece']);

        $row = $this->getJson('/api/v1/articles')->assertOk()->json('data.0');

        $this->assertArrayNotHasKey('body', $row);
        $this->assertArrayHasKey('summary', $row);
    }

    public function test_the_summary_falls_back_to_the_body_when_there_is_no_excerpt(): void
    {
        Article::factory()->published()->create([
            'slug' => 'no-excerpt',
            'excerpt' => null,
            'body' => str_repeat('word ', 100),
        ]);

        $summary = $this->getJson('/api/v1/articles/no-excerpt')->json('data.summary');

        $this->assertNotEmpty($summary);
        $this->assertLessThanOrEqual(164, mb_strlen($summary));
    }

    /** Following a link to a language the reader cannot read is a dead end. */
    public function test_related_articles_share_the_language(): void
    {
        Article::factory()->published()->inLanguage('hy')->create(['slug' => 'main']);
        Article::factory()->published()->inLanguage('hy')->create(['slug' => 'also-armenian']);
        Article::factory()->published()->inLanguage('en')->create(['slug' => 'english']);

        $related = array_column($this->getJson('/api/v1/articles/main')->json('meta.related'), 'slug');

        $this->assertSame(['also-armenian'], $related);
    }

    public function test_an_article_never_relates_to_itself(): void
    {
        Article::factory()->published()->create(['slug' => 'only-one']);

        $this->getJson('/api/v1/articles/only-one')->assertOk()->assertJsonPath('meta.related', []);
    }

    /** "0 min read" reads like a bug. */
    public function test_reading_time_is_never_zero(): void
    {
        Article::factory()->published()->create(['slug' => 'tiny', 'body' => 'Short.']);

        $this->assertSame(1, $this->getJson('/api/v1/articles/tiny')->json('data.reading_minutes'));
    }

    public function test_an_empty_archive_is_an_empty_list_not_an_error(): void
    {
        $this->getJson('/api/v1/articles')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.available_languages', [])
            ->assertJsonPath('pagination.total', 0);
    }
}
