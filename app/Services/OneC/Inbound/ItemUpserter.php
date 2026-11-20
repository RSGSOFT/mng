<?php

namespace App\Services\OneC\Inbound;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\Unit;
use App\Support\ItemCodes;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Items from 1C (BR-I.13): `sku` = 1C code (non-unique), unit by GUID (required), group by GUID
 * (optional), VAT "12" => 1200 bp, "exempt" => 0 + is_vat_exempt. `min_order_qty` and `order_step`
 * are CRM-local and never touched. `barcodes` (optional list) replaces the item's 1C barcode list;
 * the lists of a whole section are written together in flushSeen() (a few queries per 500 items).
 */
class ItemUpserter extends CatalogUpserter
{
    /** @var array<string, int|null> */
    protected array $unitIds = [];

    /** @var array<string, int|null> */
    protected array $categoryIds = [];

    /** @var array<int, array{index: int, guid: string, barcodes: list<string>}> item id => new 1C barcode list */
    protected array $pendingBarcodes = [];

    protected ?ProcessingResult $barcodeResult = null;

    protected function modelClass(): string
    {
        return Item::class;
    }

    protected function section(): string
    {
        return 'items';
    }

    protected function map(array $record, int $index, ProcessingResult $result): ?array
    {
        $guid = strtolower((string) $record['id']);
        $unitGuid = strtolower((string) $record['unit_id']);
        $unitId = $this->unitIds[$unitGuid] ??= Unit::query()->where('external_id', $unitGuid)->value('id');

        if ($unitId === null) {
            $result->fail('items', $index, $guid, 'unknown_reference', "unit {$unitGuid} not found");

            return null;
        }

        $categoryId = null;

        if (isset($record['group_id'])) {
            $groupGuid = strtolower((string) $record['group_id']);
            $categoryId = $this->categoryIds[$groupGuid] ??= Category::query()->where('external_id', $groupGuid)->value('id');

            if ($categoryId === null) {
                $result->warn('items', $index, $guid, 'unknown_reference', "group {$groupGuid} not found; item left without category");
            }
        }

        $exempt = $record['vat_rate'] === 'exempt';

        return [
            ...$this->sharedFields($record),
            ...$this->prices($record, $index, $guid, $result),
            'sku' => (string) $record['code'],
            'article' => isset($record['article']) && $record['article'] !== '' ? (string) $record['article'] : null,
            'name' => (string) $record['name'],
            'description' => $record['description'] ?? null,
            'type' => ItemType::from((string) $record['type'])->value,
            'category_id' => $categoryId,
            'unit_id' => $unitId,
            'tax_rate_bp' => $exempt ? 0 : (int) bcmul((string) $record['vat_rate'], '100', 0),
            'is_vat_exempt' => $exempt,
        ];
    }

    /**
     * The barcode list is part of the change hash only when 1C sends the key, so hashes of older
     * senders stay the same.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    protected function hashOnly(array $record): array
    {
        return array_key_exists('barcodes', $record) ? ['barcodes' => ItemBarcode::normalizeList($record['barcodes'])] : [];
    }

    /**
     * Queues the record's barcode list (absent key = keep the stored list; null or [] = clear it).
     *
     * @param  array<string, mixed>  $record
     */
    protected function afterUpsert(Model $model, array $record, int $index, ProcessingResult $result): void
    {
        if (! array_key_exists('barcodes', $record) || ! is_array($record['barcodes'] ?? [])) {
            return;
        }

        $this->pendingBarcodes[(int) $model->getKey()] = [
            'index' => $index,
            'guid' => strtolower((string) $record['id']),
            'barcodes' => ItemBarcode::normalizeList($record['barcodes']),
        ];
        $this->barcodeResult = $result;
    }

    public function flushSeen(?string $snapshotId): void
    {
        $this->flushBarcodes();
        parent::flushSeen($snapshotId);
    }

    /**
     * Writes the queued barcode lists in bulk: one read of the stored rows, one delete and one insert
     * per 500 items, then one lookup of the codes other items also carry (a warning, never a failure).
     */
    public function flushBarcodes(): void
    {
        $pending = $this->pendingBarcodes;
        $result = $this->barcodeResult;
        $this->pendingBarcodes = [];
        $this->barcodeResult = null;

        if ($pending === [] || $result === null) {
            return;
        }

        foreach (array_chunk($pending, 500, preserve_keys: true) as $chunk) {
            DB::transaction(fn () => $this->syncBarcodes($chunk));
        }

        $this->warnSharedBarcodes($pending, $result);
    }

    /**
     * @param  array<int, array{index: int, guid: string, barcodes: list<string>}>  $chunk
     */
    protected function syncBarcodes(array $chunk): void
    {
        $stored = ItemBarcode::query()->whereIn('item_id', array_keys($chunk))->get(['id', 'item_id', 'barcode'])->groupBy('item_id');
        $deleteIds = [];
        $inserts = [];
        $now = now();

        foreach ($chunk as $itemId => $entry) {
            $current = $stored->get($itemId)?->pluck('barcode', 'id')->all() ?? [];

            foreach ($current as $id => $barcode) {
                if (! in_array($barcode, $entry['barcodes'], true)) {
                    $deleteIds[] = $id;
                }
            }

            foreach (array_diff($entry['barcodes'], $current) as $barcode) {
                $inserts[] = ['item_id' => $itemId, 'barcode' => $barcode, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach (array_chunk($deleteIds, 500) as $ids) {
            ItemBarcode::query()->whereKey($ids)->delete();
        }

        foreach (array_chunk($inserts, 500) as $rows) {
            ItemBarcode::query()->insert($rows);
        }
    }

    /**
     * A barcode that another (not deleted) item also carries, in its 1C list or as its local print
     * barcode, is kept but reported as `barcode_shared`.
     *
     * @param  array<int, array{index: int, guid: string, barcodes: list<string>}>  $pending
     */
    protected function warnSharedBarcodes(array $pending, ProcessingResult $result): void
    {
        $codes = array_values(array_unique(array_merge(...array_column($pending, 'barcodes'))));
        $owners = [];

        foreach (array_chunk($codes, 500) as $chunk) {
            $rows = ItemBarcode::query()->whereIn('barcode', $chunk)->get(['item_id', 'barcode'])->map(fn (ItemBarcode $row): array => [$row->item_id, $row->barcode])
                ->concat(Item::query()->whereIn('barcode', $chunk)->get(['id', 'barcode'])->map(fn (Item $item): array => [$item->id, $item->barcode]));

            foreach ($rows as [$itemId, $barcode]) {
                $owners[strtoupper((string) $barcode)][(int) $itemId] = true;
            }
        }

        $shared = [];

        foreach ($pending as $itemId => $entry) {
            foreach ($entry['barcodes'] as $barcode) {
                $others = array_diff(array_keys($owners[strtoupper($barcode)] ?? []), [$itemId]);

                if ($others !== []) {
                    $shared[$itemId][$barcode] = $others;
                }
            }
        }

        if ($shared === []) {
            return;
        }

        $skus = Item::query()->whereIn('id', array_unique(array_merge(...array_merge(...array_map('array_values', $shared)))))->pluck('sku', 'id');

        foreach ($shared as $itemId => $barcodes) {
            $parts = [];

            foreach ($barcodes as $barcode => $others) {
                $codes = array_filter(array_map(fn (int $id): ?string => $skus[$id] ?? null, $others));

                if ($codes !== []) {
                    $parts[] = $barcode.' (item '.implode(', ', $codes).')';
                }
            }

            if ($parts !== []) {
                $result->warn('items', $pending[$itemId]['index'], $pending[$itemId]['guid'], 'barcode_shared', mb_substr('barcode also used by another item: '.implode('; ', $parts), 0, 500));
            }
        }
    }

    /**
     * The item's single sale (out) and purchase (in) price (rev. 4). 1C is the master: an absent
     * key leaves the stored price unchanged, an explicit null clears it. Currency defaults to the
     * CRM base currency; more decimals than the currency allows are rounded half-up with a warning.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    protected function prices(array $record, int $index, string $guid, ProcessingResult $result): array
    {
        $fields = [];

        foreach (['sale', 'purchase'] as $kind) {
            if (! array_key_exists($kind.'_price', $record)) {
                continue;
            }

            if ($record[$kind.'_price'] === null) {
                $fields[$kind.'_price_minor'] = null;
                $fields[$kind.'_currency'] = null;

                continue;
            }

            $currency = strtoupper((string) ($record[$kind.'_currency'] ?? config('crm.base_currency')));
            [$money, $rounded] = Money::fromMajorRoundedHalfUp((string) $record[$kind.'_price'], $currency);

            if ($rounded) {
                $result->warn('items', $index, $guid, 'price_rounded', "{$kind}_price rounded to {$money->toMajor()}");
            }

            $fields[$kind.'_price_minor'] = $money->amount;
            $fields[$kind.'_currency'] = $currency;
        }

        if (is_bool($record['prices_include_vat'] ?? null)) {
            $fields['prices_include_vat'] = $record['prices_include_vat'];
        }

        return $fields;
    }

    /**
     * Fields shared with the CRM item form (BR-I.13a / BR-I.13b): written only when 1C sends a
     * non-empty value (codes) or an explicit boolean (is_serialized). Absent, null or "" never
     * wipes what is stored, whether it came from 1C or was entered in the CRM.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    protected function sharedFields(array $record): array
    {
        $fields = [];

        foreach (['accountant_code', 'class_code', 'package_code'] as $field) {
            $value = ItemCodes::clean($record[$field] ?? null);

            if ($value !== null) {
                $fields[$field] = $value;
            }
        }

        if (is_bool($record['is_serialized'] ?? null)) {
            // TODO Spec 06: once the CRM serial registry exists, refuse to clear the flag while serials are on stock.
            $fields['is_serialized'] = $record['is_serialized'];
        }

        return $fields;
    }
}
