<?php

namespace App\Models;

use Database\Factories\CompanyLocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of our own places (office, showroom, service centre, warehouse) with names and addresses in
 * uz/ru/en. Public, active rows are what the Telegram assistant may tell an outside person.
 *
 * @property array<string, string> $names
 * @property array<string, string>|null $addresses
 * @property array<string, string>|null $working_hours
 */
#[Fillable(['kind', 'names', 'addresses', 'region_id', 'city_id', 'latitude', 'longitude', 'map_url', 'phone', 'email', 'working_hours', 'warehouse_id', 'is_public', 'is_active', 'sort_order'])]
class CompanyLocation extends Model
{
    /** @use HasFactory<CompanyLocationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'names' => 'array',
            'addresses' => 'array',
            'working_hours' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<CompanyLocation>  $query
     */
    public function scopeAnswerable(Builder $query): void
    {
        $query->where('is_active', true)->where('is_public', true)->orderBy('sort_order');
    }

    public function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($this->names[$locale] ?? $this->names['uz'] ?? '');
    }

    public function address(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($this->addresses[$locale] ?? $this->addresses['uz'] ?? '');
    }

    /**
     * @return HasMany<CompanyContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(CompanyContact::class);
    }
}
