<?php

namespace Database\Factories;

use App\Enums\ArticleStatus;
use App\Models\Writer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ArticleFactory extends Factory
{
    public function definition(): array
    {
        $title = fake()->sentence(6);

        return [
            'writer_id' => Writer::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1, 99999),
            'language' => 'hy',
            'excerpt' => fake()->sentence(14),
            // Blank lines between paragraphs, which is the shape the page
            // splits on.
            'body' => implode("\n\n", fake()->paragraphs(4)),
            'status' => ArticleStatus::DRAFT,
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => ArticleStatus::APPROVED,
            'published_at' => now()->subDay(),
        ]);
    }

    public function status(ArticleStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function inLanguage(string $language): static
    {
        return $this->state(fn () => ['language' => $language]);
    }
}
