<?php

namespace Database\Factories;

use App\Models\Warehouse;
use App\Models\WarehouseCell;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarehouseCell>
 */
class WarehouseCellFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'code' => strtoupper(fake()->unique()->bothify('?-##-##')),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
