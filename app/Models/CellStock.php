<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantity of a non-serialized item lying in a cell (Spec 06 section 33). Changed only through
 * `CellStorage`, which also writes the movement log.
 *
 * @property string $quantity
 */
#[Fillable(['cell_id', 'item_id', 'quantity'])]
class CellStock extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    /**
     * @return BelongsTo<WarehouseCell, $this>
     */
    public function cell(): BelongsTo
    {
        return $this->belongsTo(WarehouseCell::class, 'cell_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }
}
