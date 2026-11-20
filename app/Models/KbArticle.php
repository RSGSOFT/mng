<?php

namespace App\Models;

use App\Enums\KbArticleKind;
use App\Enums\KbArticleStatus;
use Database\Factories\KbArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Knowledge-base article the Telegram assistant answers from. One row per language; translations
 * point to the original with `translation_of_id`. Audience `customer` may be quoted to outside
 * people, `internal` only helps employees (offer advice).
 *
 * @property KbArticleKind $kind
 * @property KbArticleStatus $status
 */
#[Fillable(['kind', 'locale', 'translation_of_id', 'audience', 'status', 'title', 'body', 'keywords', 'category_id', 'item_id', 'valid_until', 'created_by', 'updated_by', 'published_by', 'published_at'])]
class KbArticle extends Model
{
    /** @use HasFactory<KbArticleFactory> */
    use HasFactory, SoftDeletes;

    public const AUDIENCE_CUSTOMER = 'customer';

    public const AUDIENCE_INTERNAL = 'internal';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['audience' => self::AUDIENCE_CUSTOMER, 'status' => 'draft'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => KbArticleKind::class,
            'status' => KbArticleStatus::class,
            'valid_until' => 'immutable_date',
            'usage_count' => 'integer',
            'last_used_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * A gap left for a person to fill, e.g. "[CHECK: working hours]" (also the Russian and Uzbek
     * markers used by drafted articles). An article with one must not reach customers.
     */
    public static function hasOpenPlaceholder(?string ...$texts): bool
    {
        return preg_match('/\[\s*(CHECK|ПРОВЕРИТЬ|TEKSHIRING)\s*:/iu', implode("\n", array_map(fn (?string $text): string => (string) $text, $texts))) === 1;
    }

    /**
     * Articles the assistant may quote to an outside person: published, for customers, not expired.
     *
     * @param  Builder<KbArticle>  $query
     */
    public function scopeAnswerable(Builder $query): void
    {
        $query->where('status', KbArticleStatus::Published)
            ->where('audience', self::AUDIENCE_CUSTOMER)
            ->where(fn (Builder $valid) => $valid->whereNull('valid_until')->orWhere('valid_until', '>=', now()->toDateString()));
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

    /**
     * @return BelongsTo<KbArticle, $this>
     */
    public function translationOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'translation_of_id');
    }
}
