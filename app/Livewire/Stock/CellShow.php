<?php

namespace App\Livewire\Stock;

use App\Models\CellMovement;
use App\Models\CellStock;
use App\Models\ItemSerial;
use App\Models\WarehouseCell;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One warehouse cell (Spec 06 section 33): the serialized units and quantities lying in it and the
 * last changes that touched it.
 */
#[Layout('layouts.app')]
class CellShow extends Component
{
    public const MOVEMENT_LIMIT = 50;

    #[Locked]
    public int $cellId;

    public function mount(WarehouseCell $cell): void
    {
        $this->authorize('view', $cell);
        $this->cellId = $cell->id;
    }

    #[Computed]
    public function cell(): WarehouseCell
    {
        return WarehouseCell::query()->with('warehouse')->findOrFail($this->cellId);
    }

    /**
     * @return Collection<int, ItemSerial>
     */
    #[Computed]
    public function serials(): Collection
    {
        return ItemSerial::query()->with('item')->where('cell_id', $this->cellId)->orderBy('serial_normalized')->get();
    }

    /**
     * @return Collection<int, CellStock>
     */
    #[Computed]
    public function stocks(): Collection
    {
        return CellStock::query()->with('item')->where('cell_id', $this->cellId)->where('quantity', '>', 0)->get()
            ->sortBy(fn (CellStock $stock): string => (string) $stock->item?->name)->values();
    }

    /**
     * @return Collection<int, CellMovement>
     */
    #[Computed]
    public function movements(): Collection
    {
        return CellMovement::query()->with(['item', 'serial', 'fromCell', 'toCell', 'causer'])
            ->where(fn (Builder $query) => $query->where('from_cell_id', $this->cellId)->orWhere('to_cell_id', $this->cellId))
            ->latest('id')
            ->limit(self::MOVEMENT_LIMIT)
            ->get();
    }

    public function render(): View
    {
        return view('livewire.stock.cell-show')->title(__('cells.show.title', ['cell' => $this->cell->code]));
    }
}
