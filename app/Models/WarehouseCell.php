<?php

namespace App\Models;

use Database\Factories\WarehouseCellFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A storage place inside a warehouse (Spec 06 section 33), e.g. `A-01-03`. 1C owns the stock totals
 * per warehouse; the CRM records in which cell each unit lies. Cells are switched off, never deleted.
 */
#[Fillable(['warehouse_id', 'code', 'note', 'is_active', 'created_by'])]
class WarehouseCell extends Model
{
    /** @use HasFactory<WarehouseCellFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Cells are never deleted; switch the cell off.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Serialized units lying in the cell.
     *
     * @return HasMany<ItemSerial, $this>
     */
    public function serials(): HasMany
    {
        return $this->hasMany(ItemSerial::class, 'cell_id');
    }

    /**
     * Quantities of non-serialized items lying in the cell.
     *
     * @return HasMany<CellStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(CellStock::class, 'cell_id');
    }
}
