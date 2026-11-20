<?php

namespace Database\Factories;

use App\Enums\AgreementBlockKind;
use App\Models\AgreementBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A library block without variants; add them with AgreementBlockVariant::factory()->for($block, 'block').
 *
 * @extends Factory<AgreementBlock>
 */
class AgreementBlockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'block_'.fake()->unique()->numerify('#####'),
            'kind' => AgreementBlockKind::Numbered,
            'position' => 0,
            'is_active' => true,
        ];
    }

    public function plain(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => AgreementBlockKind::Plain]);
    }
}
