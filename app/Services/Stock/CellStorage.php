<?php

namespace App\Services\Stock;

use App\Models\CellMovement;
use App\Models\CellStock;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\ItemStock;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\Exceptions\StockActionException;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * Cell storage (Spec 06 section 33). 1C owns the stock totals per warehouse; this service records
 * where inside the warehouse the goods lie: serialized units carry their cell (`item_serials.cell_id`),
 * other items have a quantity per cell (`cell_stocks`). Every change is written to `cell_movements`.
 * Nothing here changes a stock total or is sent to 1C.
 */
class CellStorage
{
    public const CODE_MAX = 32;

    /** Upper case, no spaces: "a 01-03" and "A01-03" are the same cell. */
    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', trim($code)));
    }

    public static function validCode(string $code): bool
    {
        return preg_match('/^[A-Z0-9][A-Z0-9._\/-]{0,'.(self::CODE_MAX - 1).'}$/', $code) === 1;
    }

    /**
     * Adds cells to a warehouse; codes that already exist or are malformed are reported back.
     *
     * @param  list<string>  $codes
     * @return array{created: list<string>, existing: list<string>, invalid: list<string>}
     */
    public function createCells(Warehouse $warehouse, array $codes, ?User $user): array
    {
        $result = ['created' => [], 'existing' => [], 'invalid' => []];
        $known = WarehouseCell::query()->where('warehouse_id', $warehouse->id)->pluck('code')->flip();

        foreach ($codes as $raw) {
            $code = self::normalizeCode($raw);

            if ($code === '') {
                continue;
            }

            if (! self::validCode($code)) {
                $result['invalid'][] = mb_substr($raw, 0, 40);

                continue;
            }

            if ($known->has($code)) {
                $result['existing'][] = $code;

                continue;
            }

            WarehouseCell::query()->create(['warehouse_id' => $warehouse->id, 'code' => $code, 'created_by' => $user?->id]);
            $known->put($code, true);
            $result['created'][] = $code;
        }

        return $result;
    }

    /** The cell with this code (as typed or scanned) in the warehouse. */
    public function find(int $warehouseId, string $code): ?WarehouseCell
    {
        return WarehouseCell::query()->where('warehouse_id', $warehouseId)->where('code', self::normalizeCode($code))->first();
    }

    /**
     * Puts a serialized unit into a cell, or takes it out (`$cell` null). The unit must be on hand
     * in the warehouse of the cell.
     *
     * @param  array{document_type?: string|null, document_id?: int|null}  $document
     */
    public function placeSerial(ItemSerial $serial, ?WarehouseCell $cell, ?User $user, string $reason = CellMovement::MOVED, array $document = []): ItemSerial
    {
        return DB::transaction(function () use ($serial, $cell, $user, $reason, $document): ItemSerial {
            $serial = ItemSerial::query()->lockForUpdate()->findOrFail($serial->id);

            if ($serial->warehouse_id === null || ! $serial->status->isOnHand()) {
                throw new StockActionException('cell_serial_not_on_hand', ['serial' => $serial->serial_normalized]);
            }

            if ($cell !== null) {
                $this->assertUsable($cell);

                if ($cell->warehouse_id !== $serial->warehouse_id) {
                    throw new StockActionException('cell_other_warehouse', ['cell' => $cell->code]);
                }
            }

            $from = $serial->cell_id;

            if ($from === $cell?->id) {
                return $serial;
            }

            $serial->forceFill(['cell_id' => $cell?->id])->save();
            $this->log($serial->warehouse_id, $serial->item_id, $serial->id, $from, $cell?->id, '1', $cell === null ? CellMovement::REMOVED : $reason, $user, $document);

            return $serial;
        });
    }

    /**
     * Records a quantity of a non-serialized item as lying in a cell (put-away from the receiving area).
     *
     * @param  array{document_type?: string|null, document_id?: int|null}  $document
     */
    public function addQuantity(WarehouseCell $cell, Item $item, string $quantity, ?User $user, string $reason = CellMovement::PLACED, array $document = []): void
    {
        $quantity = $this->quantity($item, $quantity);
        $this->assertUsable($cell);

        DB::transaction(function () use ($cell, $item, $quantity, $user, $reason, $document): void {
            $this->change($cell, $item, $quantity);
            $this->log($cell->warehouse_id, $item->id, null, null, $cell->id, $quantity, $reason, $user, $document);
        });
    }

    /**
     * Takes a quantity of a non-serialized item out of a cell (picked for a delivery, written off, corrected).
     *
     * @param  array{document_type?: string|null, document_id?: int|null}  $document
     */
    public function takeQuantity(WarehouseCell $cell, Item $item, string $quantity, ?User $user, string $reason = CellMovement::REMOVED, array $document = []): void
    {
        $quantity = $this->quantity($item, $quantity);

        DB::transaction(function () use ($cell, $item, $quantity, $user, $reason, $document): void {
            $this->change($cell, $item, '-'.$quantity);
            $this->log($cell->warehouse_id, $item->id, null, $cell->id, null, $quantity, $reason, $user, $document);
        });
    }

    /** Moves a quantity of a non-serialized item between two cells of one warehouse. */
    public function moveQuantity(WarehouseCell $from, WarehouseCell $to, Item $item, string $quantity, ?User $user): void
    {
        $quantity = $this->quantity($item, $quantity);
        $this->assertUsable($to);

        if ($from->warehouse_id !== $to->warehouse_id) {
            throw new StockActionException('cell_other_warehouse', ['cell' => $to->code]);
        }

        if ($from->id === $to->id) {
            throw new StockActionException('cell_same');
        }

        DB::transaction(function () use ($from, $to, $item, $quantity, $user): void {
            $this->change($from, $item, '-'.$quantity);
            $this->change($to, $item, $quantity);
            $this->log($from->warehouse_id, $item->id, null, $from->id, $to->id, $quantity, CellMovement::MOVED, $user, []);
        });
    }

    /** Quantity of a non-serialized item in one cell. */
    public function quantityIn(WarehouseCell $cell, int $itemId): string
    {
        return (string) (CellStock::query()->where('cell_id', $cell->id)->where('item_id', $itemId)->value('quantity') ?? '0');
    }

    /**
     * Where an item lies in a warehouse: cells with the on-hand serial count (serialized) or the
     * quantity (other items), fullest first.
     *
     * @return list<array{cell: WarehouseCell, quantity: string}>
     */
    public function cellsWith(int $warehouseId, Item $item): array
    {
        $cells = WarehouseCell::query()->where('warehouse_id', $warehouseId)->get()->keyBy('id');

        $rows = $item->is_serialized
            ? ItemSerial::query()->where('item_id', $item->id)->where('warehouse_id', $warehouseId)->whereNotNull('cell_id')
                ->selectRaw('cell_id, count(*) as quantity')->groupBy('cell_id')->pluck('quantity', 'cell_id')
            : CellStock::query()->where('item_id', $item->id)->where('quantity', '>', 0)->whereIn('cell_id', $cells->keys())->pluck('quantity', 'cell_id');

        return $rows->map(fn ($quantity, $cellId): ?array => $cells->has($cellId) ? ['cell' => $cells[$cellId], 'quantity' => Quantity::trimmed((string) $quantity)] : null)
            ->filter()
            ->sortByDesc(fn (array $row): float => (float) $row['quantity'])
            ->values()
            ->all();
    }

    /**
     * Goods in a warehouse that have no cell yet, against the 1C total: per item the on-hand quantity
     * (serial count for serialized items, the 1C quantity otherwise), the quantity in cells and the
     * difference. A negative difference means more was put into cells than 1C reports.
     *
     * @return list<array{item: Item, on_hand: string, in_cells: string, unplaced: string}>
     */
    public function unplaced(int $warehouseId): array
    {
        $cellIds = WarehouseCell::query()->where('warehouse_id', $warehouseId)->pluck('id');
        $rows = [];

        $serials = ItemSerial::query()->where('warehouse_id', $warehouseId)->whereIn('status', ['available', 'reserved', 'returned', 'quarantined'])
            ->selectRaw('item_id, count(*) as on_hand, count(cell_id) as in_cells')->groupBy('item_id')->get();

        foreach ($serials as $row) {
            $rows[(int) $row->item_id] = ['on_hand' => (string) $row->on_hand, 'in_cells' => (string) $row->in_cells];
        }

        $placed = CellStock::query()->whereIn('cell_id', $cellIds)->where('quantity', '>', 0)->selectRaw('item_id, sum(quantity) as in_cells')->groupBy('item_id')->pluck('in_cells', 'item_id');
        $stocks = ItemStock::query()->where('warehouse_id', $warehouseId)->whereHas('item', fn ($query) => $query->where('is_serialized', false))->pluck('quantity', 'item_id');

        foreach ($stocks->keys()->merge($placed->keys())->unique() as $itemId) {
            if (! isset($rows[(int) $itemId])) {
                $rows[(int) $itemId] = ['on_hand' => (string) ($stocks[$itemId] ?? '0'), 'in_cells' => (string) ($placed[$itemId] ?? '0')];
            }
        }

        $items = Item::query()->withTrashed()->whereKey(array_keys($rows))->get()->keyBy('id');
        $result = [];

        foreach ($rows as $itemId => $row) {
            $difference = bcsub($row['on_hand'], $row['in_cells'], Quantity::SCALE);

            if ($items->has($itemId) && bccomp($difference, '0', Quantity::SCALE) !== 0) {
                $result[] = ['item' => $items[$itemId], 'on_hand' => Quantity::trimmed(bcadd($row['on_hand'], '0', Quantity::SCALE)), 'in_cells' => Quantity::trimmed(bcadd($row['in_cells'], '0', Quantity::SCALE)), 'unplaced' => Quantity::trimmed($difference)];
            }
        }

        usort($result, fn (array $a, array $b): int => strcmp((string) $a['item']->name, (string) $b['item']->name));

        return $result;
    }

    protected function assertUsable(WarehouseCell $cell): void
    {
        if (! $cell->is_active) {
            throw new StockActionException('cell_inactive', ['cell' => $cell->code]);
        }
    }

    protected function quantity(Item $item, string $quantity): string
    {
        if ($item->is_serialized) {
            throw new StockActionException('cell_serialized_by_serial');
        }

        $quantity = Quantity::normalize($quantity);

        if (! Quantity::isDecimal($quantity) || bccomp($quantity, '0', Quantity::SCALE) <= 0) {
            throw new StockActionException('quantity_invalid');
        }

        return Quantity::toStorage($quantity);
    }

    /** Adds a signed quantity to the cell balance under a row lock; the balance never goes below zero. */
    protected function change(WarehouseCell $cell, Item $item, string $delta): void
    {
        $stock = CellStock::query()->where('cell_id', $cell->id)->where('item_id', $item->id)->lockForUpdate()->first()
            ?? CellStock::query()->create(['cell_id' => $cell->id, 'item_id' => $item->id, 'quantity' => '0']);
        $next = bcadd((string) $stock->quantity, $delta, Quantity::SCALE);

        if (bccomp($next, '0', Quantity::SCALE) < 0) {
            throw new StockActionException('cell_short', ['cell' => $cell->code, 'qty' => Quantity::trimmed((string) $stock->quantity)]);
        }

        $stock->forceFill(['quantity' => $next])->save();
    }

    /**
     * @param  array{document_type?: string|null, document_id?: int|null}  $document
     */
    public function log(int $warehouseId, int $itemId, ?int $serialId, ?int $fromCellId, ?int $toCellId, string $quantity, string $reason, ?User $user, array $document = []): void
    {
        CellMovement::query()->create([
            'warehouse_id' => $warehouseId,
            'item_id' => $itemId,
            'item_serial_id' => $serialId,
            'from_cell_id' => $fromCellId,
            'to_cell_id' => $toCellId,
            'quantity' => $quantity,
            'reason' => $reason,
            'document_type' => $document['document_type'] ?? null,
            'document_id' => $document['document_id'] ?? null,
            'causer_id' => $user?->id,
            'created_at' => now(),
        ]);
    }
}
