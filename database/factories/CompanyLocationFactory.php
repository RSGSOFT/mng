<?php

namespace Database\Factories;

use App\Models\CompanyLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyLocation>
 */
class CompanyLocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company();
        $address = fake()->streetAddress();

        return [
            'kind' => 'office',
            'names' => ['uz' => $name, 'ru' => $name, 'en' => $name],
            'addresses' => ['uz' => $address, 'ru' => $address, 'en' => $address],
            'phone' => fake()->numerify('+99871#######'),
            'is_public' => true,
            'is_active' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => ['is_public' => false]);
    }
}
