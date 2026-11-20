<?php

namespace App\Models;

use App\Enums\AssistantRunPurpose;
use App\Enums\AssistantRunStatus;
use Database\Factories\AssistantRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Claude API call: what it was for, which model answered, token usage and the outcome. The
 * audit trail and the cost report of the assistant. `result` keeps structured output (for offer
 * advice: the suggested lines and the reasons); message text lives in assistant_messages.
 *
 * @property AssistantRunPurpose $purpose
 * @property AssistantRunStatus $status
 * @property array<string, mixed>|null $result
 */
#[Fillable(['purpose', 'assistant_conversation_id', 'subject_type', 'subject_id', 'user_id', 'status', 'model', 'stop_reason', 'request_id', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'latency_ms', 'attempts', 'result', 'error', 'started_at', 'finished_at'])]
class AssistantRun extends Model
{
    /** @use HasFactory<AssistantRunFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'queued'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AssistantRunPurpose::class,
            'status' => AssistantRunStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'latency_ms' => 'integer',
            'attempts' => 'integer',
            'result' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
