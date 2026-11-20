<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question the assistant could not answer from the knowledge base. The list of open gaps is
 * the to-do list for whoever teaches the bot; resolving one links the article that now answers it.
 */
#[Fillable(['assistant_conversation_id', 'question', 'locale', 'status', 'occurrences', 'kb_article_id', 'resolved_by', 'resolved_at'])]
class KbGap extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_ANSWERED = 'answered';

    public const STATUS_DISMISSED = 'dismissed';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => self::STATUS_OPEN, 'occurrences' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurrences' => 'integer', 'resolved_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<AssistantConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }

    /**
     * @return BelongsTo<KbArticle, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(KbArticle::class, 'kb_article_id');
    }
}
