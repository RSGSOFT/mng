<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\ItemBarcode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemBarcode>
 */
class ItemBarcodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'barcode' => self::ean13('478'.fake()->unique()->numerify('#########')),
        ];
    }

    /**
     * A valid EAN-13 from its first 12 digits (appends the check digit).
     */
    public static function ean13(string $firstTwelveDigits): string
    {
        $sum = 0;

        foreach (str_split($firstTwelveDigits) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
        }

        return $firstTwelveDigits.((10 - $sum % 10) % 10);
    }
}
