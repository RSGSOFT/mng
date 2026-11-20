<?php

namespace App\Models;

use Database\Factories\SolutionTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An approved POS equipment set for a kind of business (shop, restaurant, pharmacy...). The
 * assistant explains requirements from it and the offer advisor proposes its lines, so advice
 * comes from sets the company agreed on, not from the model's guess.
 *
 * @property array<string, string> $names
 * @property array<string, string>|null $descriptions
 */
#[Fillable(['code', 'names', 'descriptions', 'business_type', 'qualifying_questions', 'is_active', 'sort_order', 'created_by', 'updated_by'])]
class SolutionTemplate extends Model
{
    /** @use HasFactory<SolutionTemplateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['names' => 'array', 'descriptions' => 'array', 'is_active' => 'boolean'];
    }

    public function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($this->names[$locale] ?? $this->names['uz'] ?? $this->code);
    }

    /**
     * @return HasMany<SolutionTemplateLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SolutionTemplateLine::class)->orderBy('sort_order');
    }
}
