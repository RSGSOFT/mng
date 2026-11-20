<?php

namespace Database\Factories;

use App\Enums\KbArticleKind;
use App\Enums\KbArticleStatus;
use App\Models\KbArticle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KbArticle>
 */
class KbArticleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => KbArticleKind::Faq,
            'locale' => 'uz',
            'audience' => KbArticle::AUDIENCE_CUSTOMER,
            'status' => KbArticleStatus::Draft,
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes) => ['status' => KbArticleStatus::Published, 'published_at' => now()]);
    }

    public function internal(): static
    {
        return $this->state(fn (array $attributes) => ['audience' => KbArticle::AUDIENCE_INTERNAL]);
    }
}
