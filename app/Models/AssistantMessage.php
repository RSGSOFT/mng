<?php

namespace App\Models;

use App\Enums\AssistantRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of an assistant conversation, with its text. `sources` lists the knowledge-base
 * articles, items, locations and contacts an assistant answer was built from.
 *
 * @property AssistantRole $role
 * @property array<int, array{type: string, id: int}>|null $sources
 */
#[Fillable(['assistant_conversation_id', 'role', 'telegram_message_id', 'reply_to_message_id', 'telegram_contact_id', 'user_id', 'assistant_run_id', 'body', 'sources', 'created_at'])]
class AssistantMessage extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => AssistantRole::class,
            'telegram_message_id' => 'integer',
            'reply_to_message_id' => 'integer',
            'sources' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AssistantConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }

    /**
     * @return BelongsTo<TelegramContact, $this>
     */
    public function telegramContact(): BelongsTo
    {
        return $this->belongsTo(TelegramContact::class);
    }

    /**
     * @return BelongsTo<AssistantRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AssistantRun::class, 'assistant_run_id');
    }
}
