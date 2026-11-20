<?php

namespace Database\Factories;

use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The default Russian variant of a block with two points.
 *
 * @extends Factory<AgreementBlockVariant>
 */
class AgreementBlockVariantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'block_id' => AgreementBlock::factory(),
            'locale' => 'ru',
            'name' => fake()->words(2, true),
            'title' => fake()->words(2, true),
            'body' => "First point.\n\nSecond point.",
            'is_default' => true,
            'is_active' => true,
            'position' => 1,
        ];
    }
}
