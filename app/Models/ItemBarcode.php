<?php

namespace App\Models;

use Database\Factories\ItemBarcodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One barcode of an item from the 1C barcode list (items payload `barcodes`, Spec 02). 1C owns the
 * list and replaces it whole; the CRM only reads it to find items by a scanned code. The same code
 * may belong to several items (1C allows it; the import warns). `items.barcode` is a different,
 * CRM-local field: the barcode printed on price tags.
 */
#[Fillable(['item_id', 'barcode'])]
class ItemBarcode extends Model
{
    /** @use HasFactory<ItemBarcodeFactory> */
    use HasFactory;

    /** Most barcodes one item may carry. */
    public const MAX_PER_ITEM = 50;

    /** Longest barcode accepted. */
    public const MAX_LENGTH = 64;

    /** Allowed characters: printable ASCII without the space (codes 33-126). */
    public const PATTERN = '/^[!-~]+$/';

    /**
     * A 1C barcode list as stored: entries trimmed, empty ones dropped, duplicates removed (ignoring
     * case, the first spelling wins), order kept. Non-string entries are skipped (the validator
     * rejects them first).
     *
     * @param  array<mixed>|null  $values
     * @return list<string>
     */
    public static function normalizeList(?array $values): array
    {
        $list = [];

        foreach ($values ?? [] as $value) {
            $barcode = is_string($value) ? trim($value) : '';

            if ($barcode !== '' && ! isset($list[strtoupper($barcode)])) {
                $list[strtoupper($barcode)] = $barcode;
            }
        }

        return array_values($list);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
