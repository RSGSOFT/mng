<?php

namespace App\Models;

use App\Enums\AgreementBlockKind;
use App\Models\Concerns\LogsActivity;
use Database\Factories\AgreementBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A block of the agreement constructor's library: one section of an agreement ("Payment",
 * "Delivery") or a plain part (preamble, requisites). Its text lives in variants per language;
 * templates list block codes, agreements keep a frozen copy of the chosen variant.
 *
 * @property AgreementBlockKind $kind
 */
#[Fillable(['code', 'kind', 'position', 'is_active'])]
class AgreementBlock extends Model
{
    /** @use HasFactory<AgreementBlockFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => AgreementBlockKind::class, 'is_active' => 'boolean', 'position' => 'integer'];
    }

    /**
     * @return HasMany<AgreementBlockVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(AgreementBlockVariant::class, 'block_id')->orderBy('position')->orderBy('id');
    }

    /** The variant a new agreement starts with: the active default of the language, else the first active one. */
    public function defaultVariant(string $locale): ?AgreementBlockVariant
    {
        return $this->variants()->where('locale', $locale)->where('is_active', true)->reorder()->orderByDesc('is_default')->orderBy('position')->orderBy('id')->first();
    }

    /** Name shown in lists: the default variant's name in the interface language, else the code. */
    public function displayName(string $locale): string
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();
        $variant = $variants->where('locale', $locale)->sortByDesc('is_default')->first() ?? $variants->sortByDesc('is_default')->first();

        return (string) ($variant?->title ?: $variant?->name ?: $this->code);
    }
}
