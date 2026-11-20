<?php

namespace App\Livewire\Stock;

use App\Models\Item;
use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\CellStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Warehouse cells (Spec 06 section 33): the cells of one warehouse with what lies in them, adding
 * cells, the note, switching a cell off and on, and the goods that have no cell yet.
 */
#[Layout('layouts.app')]
class Cells extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $warehouse = '';

    #[Url(except: '')]
    public string $search = '';

    public bool $adding = false;

    public string $codes = '';

    /** @var array{created: list<string>, existing: list<string>, invalid: list<string>}|null */
    public ?array $added = null;

    public ?int $editingId = null;

    public string $note = '';

    public function mount(): void
    {
        $this->authorize('viewAny', WarehouseCell::class);

        if ($this->warehouseId() === null) {
            $this->warehouse = (string) ($this->warehouses->first()?->id ?? '');
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['warehouse', 'search'], true)) {
            $this->resetPage();
        }

        if ($property === 'warehouse') {
            $this->reset('added', 'editingId', 'note');
            unset($this->unplaced);
        }
    }

    /**
     * @return Collection<int, Warehouse>
     */
    #[Computed]
    public function warehouses(): Collection
    {
        return Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return LengthAwarePaginator<int, WarehouseCell>
     */
    #[Computed]
    public function cells(): LengthAwarePaginator
    {
        $search = CellStorage::normalizeCode($this->search);

        return WarehouseCell::query()
            ->where('warehouse_id', $this->warehouseId() ?? 0)
            ->when($search !== '', fn (Builder $query) => $query->where('code', 'like', '%'.$search.'%'))
            ->withCount(['serials', 'stocks as stocked_items_count' => fn (Builder $query) => $query->where('quantity', '>', 0)])
            ->orderBy('code')
            ->paginate(config('crm.per_page'));
    }

    /**
     * @return list<array{item: Item, on_hand: string, in_cells: string, unplaced: string}>
     */
    #[Computed]
    public function unplaced(): array
    {
        $warehouseId = $this->warehouseId();

        return $warehouseId === null ? [] : app(CellStorage::class)->unplaced($warehouseId);
    }

    public function addCells(CellStorage $storage): void
    {
        $this->authorize('manage', WarehouseCell::class);
        $warehouse = Warehouse::query()->where('is_active', true)->find($this->warehouseId());

        if ($warehouse === null) {
            $this->addError('codes', __('cells.errors.no_warehouse'));

            return;
        }

        $this->validate(['codes' => ['required', 'string', 'max:20000']], [], ['codes' => __('cells.add.label')]);

        $codes = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/u', $this->codes) ?: []), fn (string $code): bool => $code !== ''));
        $this->added = $storage->createCells($warehouse, $codes, auth()->user());
        $this->codes = '';
        unset($this->cells);
    }

    public function editNote(int $cellId): void
    {
        $this->authorize('manage', WarehouseCell::class);
        $cell = $this->cell($cellId);
        $this->editingId = $cell->id;
        $this->note = (string) $cell->note;
        $this->resetErrorBag('note');
    }

    public function saveNote(): void
    {
        $this->authorize('manage', WarehouseCell::class);

        if ($this->editingId === null) {
            return;
        }

        $this->validate(['note' => ['nullable', 'string', 'max:255']], [], ['note' => __('cells.fields.note')]);
        $this->cell($this->editingId)->update(['note' => trim($this->note) ?: null]);
        $this->reset('editingId', 'note');
        unset($this->cells);
        session()->flash('status', __('cells.flash.note_saved'));
    }

    public function cancelNote(): void
    {
        $this->reset('editingId', 'note');
    }

    /** Switches a cell off or on; a cell that still holds goods cannot be switched off. */
    public function toggle(int $cellId): void
    {
        $this->authorize('manage', WarehouseCell::class);
        $cell = $this->cell($cellId);

        if ($cell->is_active && ($cell->serials()->exists() || $cell->stocks()->where('quantity', '>', 0)->exists())) {
            session()->flash('error', __('cells.errors.not_empty', ['cell' => $cell->code]));

            return;
        }

        $cell->update(['is_active' => ! $cell->is_active]);
        unset($this->cells);
        session()->flash('status', __($cell->is_active ? 'cells.flash.switched_on' : 'cells.flash.switched_off', ['cell' => $cell->code]));
    }

    public function render(): View
    {
        return view('livewire.stock.cells')->title(__('cells.title'));
    }

    /** The chosen warehouse, when it is an active one. */
    protected function warehouseId(): ?int
    {
        return ctype_digit($this->warehouse) && $this->warehouses->contains('id', (int) $this->warehouse) ? (int) $this->warehouse : null;
    }

    /** A cell of the chosen warehouse. */
    protected function cell(int $cellId): WarehouseCell
    {
        return WarehouseCell::query()->where('warehouse_id', $this->warehouseId() ?? 0)->findOrFail($cellId);
    }
}
