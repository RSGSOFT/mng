<?php

namespace App\Models;

use Database\Factories\AgreementBlockVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One wording of an agreement block in one language. `name` is the drop-down label, `title` the
 * section heading (numbered blocks), `body` the points separated by a blank line. Variants of the
 * same block with the same `position` in different languages are translations of each other.
 */
#[Fillable(['block_id', 'locale', 'name', 'title', 'body', 'is_default', 'is_active', 'position'])]
class AgreementBlockVariant extends Model
{
    /** @use HasFactory<AgreementBlockVariantFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<AgreementBlock, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(AgreementBlock::class, 'block_id');
    }
}
