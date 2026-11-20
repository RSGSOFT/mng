<?php

namespace App\Support\PriceChecker;

use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\ItemStock;
use App\Services\Stock\SerialNormalizer;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * What the price checker screen shows about one item, and how a scanned code is matched to an item
 * (Spec 06 section 34): the exact barcode (local or from the 1C list), SKU or article of a sellable
 * item, a barcode match first, else a serial number.
 *
 * @phpstan-type Price array{whole: string, fraction: string|null, currency: string}
 * @phpstan-type Card array{
 *     name: string, category: string|null, sku: string|null, barcode: string|null, image: string|null,
 *     price: Price|null, unit: string|null, vat: string|null, stock: string|null
 * }
 */
final class KioskItem
{
    /** Longest code a scanner may send; anything longer is not a barcode. */
    public const MAX_CODE = 100;

    public static function find(string $code): ?Item
    {
        $code = trim($code);

        if ($code === '' || mb_strlen($code) > self::MAX_CODE) {
            return null;
        }

        $item = Item::query()->sellable()->whereScanCode($code)->orderByScanMatch($code)->first();

        if ($item !== null) {
            return $item;
        }

        $normalized = app(SerialNormalizer::class)->normalize($code)['value'] ?? Str::upper($code);
        $serial = ItemSerial::query()->where('serial_normalized', $normalized)->first();
        $item = $serial?->item;

        return $item !== null && $item->isSellable() ? $item : null;
    }

    /**
     * The card of a found item. The barcode shown is the scanned code when it is one of the item's
     * barcodes (local or 1C), else its print barcode.
     *
     * @return Card
     */
    public static function card(Item $item, string $deviceToken, string $scanned = ''): array
    {
        $item->loadMissing(['category', 'unit', 'mainImage', 'barcodes']);
        $onHand = ItemStock::query()->where('item_id', $item->id)->get()
            ->reduce(fn (string $sum, ItemStock $stock): string => bcadd($sum, bcsub((string) $stock->quantity, (string) $stock->reserved, 3), 3), '0');

        return [
            'name' => (string) $item->name,
            'category' => $item->category?->name,
            'sku' => filled($item->sku) ? (string) $item->sku : null,
            'barcode' => self::shownBarcode($item, trim($scanned)),
            'image' => $item->mainImage === null ? null : route('price-checker.image', ['token' => $deviceToken, 'image' => $item->mainImage->uuid]),
            'price' => self::price($item->salePrice()),
            'unit' => $item->unit?->name,
            'vat' => $item->is_vat_exempt ? null : ($item->prices_include_vat ? 'included' : 'excluded'),
            'stock' => bccomp($onHand, '0', 3) > 0 ? 'in' : 'out',
        ];
    }

    protected static function shownBarcode(Item $item, string $scanned): ?string
    {
        $isItemBarcode = $scanned !== '' && ($scanned === (string) $item->barcode || $item->barcodes->contains('barcode', $scanned));

        return $isItemBarcode ? $scanned : $item->printBarcode();
    }

    /**
     * A made-up item for the preview in Settings > Price checker design.
     *
     * @return Card
     */
    public static function sample(): array
    {
        return [
            'name' => __('price_checker.sample.name'),
            'category' => __('price_checker.sample.category'),
            'sku' => 'SC-3000-15',
            'barcode' => '4780012345678',
            'image' => null,
            'price' => self::price(Money::of(485000000, 'UZS')),
            'unit' => __('price_checker.sample.unit'),
            'vat' => 'included',
            'stock' => 'in',
        ];
    }

    /**
     * The amount in groups of three digits; the decimals only when they are not zero.
     *
     * @return Price|null
     */
    public static function price(?Money $price): ?array
    {
        if ($price === null) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $price->toMajor()), 2, '');
        $groups = array_reverse(array_map('strrev', str_split(strrev($whole), 3)));

        return [
            'whole' => implode("\u{00A0}", $groups),
            'fraction' => trim($fraction, '0') === '' ? null : $fraction,
            'currency' => $price->currency,
        ];
    }
}
