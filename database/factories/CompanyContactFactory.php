<?php

namespace Database\Factories;

use App\Models\CompanyContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyContact>
 */
class CompanyContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'topic' => 'sales',
            'name' => fake()->name(),
            'phone' => fake()->numerify('+99890#######'),
            'languages' => ['uz', 'ru'],
            'is_public' => true,
            'is_active' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => ['is_public' => false]);
    }
}
