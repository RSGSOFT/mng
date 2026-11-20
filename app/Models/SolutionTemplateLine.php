<?php

namespace App\Models;

use Database\Factories\SolutionTemplateLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a POS solution template: a concrete item, or a category when any item of it fits.
 * `quantity_basis` says what the quantity is per: fixed, per checkout, per store.
 */
#[Fillable(['solution_template_id', 'item_id', 'category_id', 'necessity', 'quantity', 'quantity_basis', 'note', 'sort_order'])]
class SolutionTemplateLine extends Model
{
    /** @use HasFactory<SolutionTemplateLineFactory> */
    use HasFactory;

    public const NECESSITY_REQUIRED = 'required';

    public const NECESSITY_RECOMMENDED = 'recommended';

    public const NECESSITY_OPTIONAL = 'optional';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['necessity' => self::NECESSITY_REQUIRED, 'quantity' => 1, 'quantity_basis' => 'fixed'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    /**
     * @return BelongsTo<SolutionTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SolutionTemplate::class, 'solution_template_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
