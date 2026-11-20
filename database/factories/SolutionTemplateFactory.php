<?php

namespace Database\Factories;

use App\Models\SolutionTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolutionTemplate>
 */
class SolutionTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->words(3, true);

        return [
            'code' => fake()->unique()->bothify('POS-####'),
            'names' => ['uz' => $name, 'ru' => $name, 'en' => $name],
            'business_type' => 'retail_shop',
            'is_active' => true,
        ];
    }
}
