<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\SolutionTemplate;
use App\Models\SolutionTemplateLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolutionTemplateLine>
 */
class SolutionTemplateLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'solution_template_id' => SolutionTemplate::factory(),
            'item_id' => Item::factory(),
            'necessity' => SolutionTemplateLine::NECESSITY_REQUIRED,
            'quantity' => 1,
            'quantity_basis' => 'fixed',
        ];
    }

    public function optional(): static
    {
        return $this->state(fn (array $attributes) => ['necessity' => SolutionTemplateLine::NECESSITY_OPTIONAL]);
    }
}
