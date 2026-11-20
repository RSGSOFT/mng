<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only log of cell changes (Spec 06 section 33): a unit or quantity put into a cell, moved
 * between cells, picked for a delivery or taken out when it left the stock.
 *
 * @property string $quantity
 */
#[Fillable(['warehouse_id', 'item_id', 'item_serial_id', 'from_cell_id', 'to_cell_id', 'quantity', 'reason', 'document_type', 'document_id', 'causer_id', 'created_at'])]
class CellMovement extends Model
{
    public const PLACED = 'placed';

    public const MOVED = 'moved';

    public const PICKED = 'picked';

    public const REMOVED = 'removed';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    /**
     * @return BelongsTo<ItemSerial, $this>
     */
    public function serial(): BelongsTo
    {
        return $this->belongsTo(ItemSerial::class, 'item_serial_id');
    }

    /**
     * @return BelongsTo<WarehouseCell, $this>
     */
    public function fromCell(): BelongsTo
    {
        return $this->belongsTo(WarehouseCell::class, 'from_cell_id');
    }

    /**
     * @return BelongsTo<WarehouseCell, $this>
     */
    public function toCell(): BelongsTo
    {
        return $this->belongsTo(WarehouseCell::class, 'to_cell_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'causer_id');
    }
}
