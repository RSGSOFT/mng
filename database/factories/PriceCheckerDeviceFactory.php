<?php

namespace Database\Factories;

use App\Models\PriceCheckerDevice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceCheckerDevice>
 */
class PriceCheckerDeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Price checker '.fake()->unique()->numberBetween(1, 9999),
            'location' => fake()->optional()->city(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
