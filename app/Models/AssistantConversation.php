<?php

namespace App\Models;

use App\Enums\AssistantConversationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thread of talk between the Telegram assistant and people in a chat. Holds the rolling
 * summary of older messages so a long conversation stays cheap to send to the Claude API.
 * `topic` = `staff` marks a staff-assistant conversation (Spec 03 section 25); every other value
 * is a customer conversation. The two never share a transcript.
 *
 * @property AssistantConversationStatus $status
 */
#[Fillable(['telegram_chat_id', 'message_thread_id', 'telegram_contact_id', 'customer_id', 'lead_id', 'status', 'topic', 'locale', 'summary', 'summarised_until_id', 'message_count', 'handed_off_to', 'handed_off_at', 'handoff_reason', 'last_message_at', 'closed_at'])]
class AssistantConversation extends Model
{
    public const TOPIC_STAFF = 'staff';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'open', 'message_count' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AssistantConversationStatus::class,
            'message_count' => 'integer',
            'handed_off_at' => 'immutable_datetime',
            'last_message_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TelegramChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(TelegramChat::class, 'telegram_chat_id');
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'customer_id');
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return HasMany<AssistantMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class)->orderBy('id');
    }

    /**
     * @return HasMany<AssistantRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(AssistantRun::class);
    }

    public function isStaff(): bool
    {
        return $this->topic === self::TOPIC_STAFF;
    }

    /**
     * Customer conversations only: staff-assistant talk (with CRM data) never enters a customer prompt.
     *
     * @param  Builder<AssistantConversation>  $query
     */
    public function scopeForCustomers(Builder $query): void
    {
        $query->where(fn (Builder $inner) => $inner->whereNull('topic')->orWhere('topic', '!=', self::TOPIC_STAFF));
    }

    /** The bot may answer: open and not handed to a person. */
    public function acceptsAssistantReplies(): bool
    {
        return $this->status === AssistantConversationStatus::Open;
    }
}
