<?php

namespace App\Models;

use Database\Factories\CompanyContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact of ours that may be given out by topic (sales, service, accounting, delivery). Kept
 * apart from `users` on purpose: only what is entered here, public and active, is ever shared.
 *
 * @property array<string, string>|null $positions
 * @property list<string>|null $languages
 */
#[Fillable(['company_location_id', 'user_id', 'topic', 'name', 'positions', 'phone', 'email', 'telegram_username', 'languages', 'is_public', 'is_active', 'sort_order'])]
class CompanyContact extends Model
{
    /** @use HasFactory<CompanyContactFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['positions' => 'array', 'languages' => 'array', 'is_public' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * @param  Builder<CompanyContact>  $query
     */
    public function scopeAnswerable(Builder $query): void
    {
        $query->where('is_active', true)->where('is_public', true)->orderBy('sort_order');
    }

    /**
     * @return BelongsTo<CompanyLocation, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(CompanyLocation::class, 'company_location_id');
    }
}
