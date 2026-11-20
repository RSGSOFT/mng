<?php

namespace App\Livewire\Stock;

use App\Enums\SerialStatus;
use App\Models\CellMovement;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\CellStorage;
use App\Services\Stock\Exceptions\StockActionException;
use App\Services\Stock\SerialNormalizer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cell moves (Spec 06 section 33) for a barcode scanner that types the code and presses Enter.
 * One scan field: a cell code chooses the cell, anything else is a serial number that is put into
 * the chosen cell. Quantities of items without serial numbers are put away, moved and taken out below.
 */
#[Layout('layouts.app')]
class CellMove extends Component
{
    public const SCAN_LOG_LIMIT = 50;

    #[Url(except: '')]
    public string $warehouse = '';

    public string $scanInput = '';

    #[Locked]
    public ?int $cellId = null;

    /** A scanned serial that several items of the warehouse share: the user picks the unit. */
    #[Locked]
    public string $pendingSerial = '';

    /** @var list<array{serial: string, item: string, ok: bool, message: string}> */
    public array $scans = [];

    public string $itemSearch = '';

    #[Locked]
    public ?int $itemId = null;

    public string $quantity = '';

    public string $sourceCode = '';

    public function mount(): void
    {
        $this->authorize('move', WarehouseCell::class);

        if ($this->warehouseId() === null) {
            $this->warehouse = (string) ($this->warehouses->first()?->id ?? '');
        }
    }

    public function updatedWarehouse(): void
    {
        $this->reset('cellId', 'pendingSerial', 'scanInput', 'itemSearch', 'itemId', 'quantity', 'sourceCode');
        $this->resetErrorBag();
        unset($this->cell, $this->choices, $this->item, $this->itemCells, $this->itemResults);
    }

    public function updatedItemSearch(): void
    {
        unset($this->itemResults);
    }

    /**
     * @return Collection<int, Warehouse>
     */
    #[Computed]
    public function warehouses(): Collection
    {
        return Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function cell(): ?WarehouseCell
    {
        return $this->cellId === null ? null : WarehouseCell::query()->where('warehouse_id', $this->warehouseId() ?? 0)->find($this->cellId);
    }

    /**
     * Units on hand in the warehouse that carry the pending serial number.
     *
     * @return Collection<int, ItemSerial>
     */
    #[Computed]
    public function choices(): Collection
    {
        return $this->pendingSerial === '' ? new Collection : $this->onHandSerials($this->pendingSerial);
    }

    #[Computed]
    public function item(): ?Item
    {
        return $this->itemId === null ? null : Item::query()->where('is_serialized', false)->find($this->itemId);
    }

    /**
     * @return Collection<int, Item>
     */
    #[Computed]
    public function itemResults(): Collection
    {
        $term = trim($this->itemSearch);

        if ($this->itemId !== null || mb_strlen($term) < 2) {
            return new Collection;
        }

        return Item::query()->where('is_serialized', false)
            ->whereSearchText($term)
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'sku', 'name']);
    }

    /**
     * Cells of the warehouse where the chosen item lies.
     *
     * @return list<array{cell: WarehouseCell, quantity: string}>
     */
    #[Computed]
    public function itemCells(): array
    {
        $warehouseId = $this->warehouseId();

        return $this->item === null || $warehouseId === null ? [] : app(CellStorage::class)->cellsWith($warehouseId, $this->item);
    }

    /** Enter in the scan field: a cell code chooses the cell, another value is a serial number. */
    public function scan(CellStorage $storage, SerialNormalizer $normalizer): void
    {
        $this->authorize('move', WarehouseCell::class);
        $value = trim($this->scanInput);
        $this->scanInput = '';
        $this->pendingSerial = '';
        $this->resetErrorBag('scanInput');
        unset($this->choices);
        $warehouseId = $this->warehouseId();

        if ($value === '') {
            return;
        }

        if ($warehouseId === null) {
            $this->addError('scanInput', __('cells.errors.no_warehouse'));

            return;
        }

        $scannedCell = $storage->find($warehouseId, $value);

        if ($scannedCell !== null) {
            if (! $scannedCell->is_active) {
                $this->addError('scanInput', __('cells.move.cell_off', ['cell' => $scannedCell->code]));

                return;
            }

            $this->cellId = $scannedCell->id;
            unset($this->cell);

            return;
        }

        if ($this->cell === null) {
            $this->addError('scanInput', __('cells.move.cell_unknown', ['code' => mb_substr($value, 0, 40)]));

            return;
        }

        $serial = $normalizer->normalize($value)['value'];
        $matches = $serial === null ? new Collection : $this->onHandSerials($serial);

        if ($matches->isEmpty()) {
            $this->fail(mb_substr($value, 0, 40), '', __('cells.move.not_found'));

            return;
        }

        if ($matches->count() > 1) {
            $this->pendingSerial = $serial;
            unset($this->choices);

            return;
        }

        $this->place($storage, $matches->first(), $this->cell);
    }

    /** The unit picked when several items share the scanned serial number. */
    public function placeChosen(int $serialId): void
    {
        $storage = app(CellStorage::class);
        $this->authorize('move', WarehouseCell::class);
        $serial = $this->choices->firstWhere('id', $serialId);
        $this->pendingSerial = '';
        unset($this->choices);

        if ($serial === null || $this->cell === null) {
            $this->addError('scanInput', __('cells.move.need_cell'));

            return;
        }

        $this->resetErrorBag('scanInput');
        $this->place($storage, $serial, $this->cell);
    }

    /** Enter in the item search (a scanner types the barcode): an exact barcode (local or 1C), SKU or article, else the only result. */
    public function findItem(): void
    {
        $this->authorize('move', WarehouseCell::class);
        $term = trim($this->itemSearch);

        if ($term === '') {
            return;
        }

        $exact = Item::query()->where('is_serialized', false)
            ->whereScanCode($term)
            ->orderByScanMatch($term)
            ->first();
        $item = $exact ?? ($this->itemResults->count() === 1 ? $this->itemResults->first() : null);

        if ($item !== null) {
            $this->chooseItem($item->id);
        }
    }

    public function chooseItem(int $itemId): void
    {
        $this->authorize('move', WarehouseCell::class);
        $item = Item::query()->where('is_serialized', false)->findOrFail($itemId);
        $this->itemId = $item->id;
        $this->itemSearch = '';
        $this->resetErrorBag(['itemSearch', 'quantity', 'sourceCode']);
        unset($this->item, $this->itemCells, $this->itemResults);
    }

    public function clearItem(): void
    {
        $this->reset('itemId', 'itemSearch', 'quantity', 'sourceCode');
        unset($this->item, $this->itemCells, $this->itemResults);
    }

    /** Puts the quantity into the chosen cell: from the receiving area, or from the source cell when one is given. */
    public function putQuantity(CellStorage $storage): void
    {
        $this->authorize('move', WarehouseCell::class);

        if (! $this->readyForQuantity()) {
            return;
        }

        $cell = $this->cell;
        $item = $this->item;
        $source = null;

        if (trim($this->sourceCode) !== '') {
            $source = $storage->find($cell->warehouse_id, $this->sourceCode);

            if ($source === null) {
                $this->addError('sourceCode', __('cells.move.cell_unknown', ['code' => mb_substr(trim($this->sourceCode), 0, 40)]));

                return;
            }
        }

        try {
            if ($source === null) {
                $storage->addQuantity($cell, $item, $this->quantity, auth()->user());
            } else {
                $storage->moveQuantity($source, $cell, $item, $this->quantity, auth()->user());
            }
        } catch (StockActionException $exception) {
            $this->addError('quantity', $exception->getMessage());

            return;
        }

        session()->flash('status', $source === null
            ? __('cells.move.put_done', ['item' => $item->name, 'cell' => $cell->code])
            : __('cells.move.moved_done', ['item' => $item->name, 'from' => $source->code, 'cell' => $cell->code]));
        $this->clearItem();
    }

    /** Takes the quantity out of the chosen cell (a correction). */
    public function takeQuantity(CellStorage $storage): void
    {
        $this->authorize('move', WarehouseCell::class);

        if (! $this->readyForQuantity()) {
            return;
        }

        $cell = $this->cell;
        $item = $this->item;

        try {
            $storage->takeQuantity($cell, $item, $this->quantity, auth()->user());
        } catch (StockActionException $exception) {
            $this->addError('quantity', $exception->getMessage());

            return;
        }

        session()->flash('status', __('cells.move.taken_done', ['item' => $item->name, 'cell' => $cell->code]));
        $this->clearItem();
    }

    public function render(): View
    {
        return view('livewire.stock.cell-move')->title(__('cells.move.title'));
    }

    /** Puts one unit into the cell and adds the result to the scan list. */
    protected function place(CellStorage $storage, ItemSerial $serial, WarehouseCell $cell): void
    {
        $from = $serial->cell?->code;
        $itemName = (string) $serial->item?->name;

        if ($serial->cell_id === $cell->id) {
            $this->logScan($serial->serial_normalized, $itemName, true, __('cells.move.already', ['cell' => $cell->code]));

            return;
        }

        try {
            $storage->placeSerial($serial, $cell, auth()->user(), $from === null ? CellMovement::PLACED : CellMovement::MOVED);
        } catch (StockActionException $exception) {
            $this->fail($serial->serial_normalized, $itemName, $exception->getMessage());

            return;
        }

        $this->logScan($serial->serial_normalized, $itemName, true, $from === null
            ? __('cells.move.placed', ['cell' => $cell->code])
            : __('cells.move.moved', ['from' => $from, 'cell' => $cell->code]));
    }

    protected function fail(string $serial, string $itemName, string $message): void
    {
        $this->addError('scanInput', $serial.': '.$message);
        $this->logScan($serial, $itemName, false, $message);
    }

    protected function logScan(string $serial, string $itemName, bool $ok, string $message): void
    {
        array_unshift($this->scans, ['serial' => $serial, 'item' => $itemName, 'ok' => $ok, 'message' => $message]);
        $this->scans = array_slice($this->scans, 0, self::SCAN_LOG_LIMIT);
    }

    /** A cell and an item must be chosen before a quantity is changed. */
    protected function readyForQuantity(): bool
    {
        $this->resetErrorBag(['itemSearch', 'quantity', 'sourceCode']);

        if ($this->cell === null) {
            $this->addError('quantity', __('cells.move.need_cell'));

            return false;
        }

        if ($this->item === null) {
            $this->addError('itemSearch', __('cells.move.need_item'));

            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, ItemSerial>
     */
    protected function onHandSerials(string $serial): Collection
    {
        return ItemSerial::query()->with(['item', 'cell'])
            ->where('warehouse_id', $this->warehouseId() ?? 0)
            ->where('serial_normalized', $serial)
            ->whereIn('status', array_filter(SerialStatus::cases(), fn (SerialStatus $status): bool => $status->isOnHand()))
            ->orderBy('id')
            ->get();
    }

    /** The chosen warehouse, when it is an active one. */
    protected function warehouseId(): ?int
    {
        return ctype_digit($this->warehouse) && $this->warehouses->contains('id', (int) $this->warehouse) ? (int) $this->warehouse : null;
    }
}
