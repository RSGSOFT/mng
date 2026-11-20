<?php

namespace App\Services\Assistant;

use App\Enums\AssistantRole;
use App\Enums\AssistantRunPurpose;
use App\Enums\AssistantRunStatus;
use App\Enums\Locale;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantRun;
use App\Models\TelegramChat;
use App\Models\TelegramLink;
use App\Models\User;
use App\Services\Telegram\Exceptions\TelegramException;
use App\Services\Telegram\TelegramClient;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Produces one staff-assistant reply (Spec 03 section 25): the asking user is taken from the run
 * and checked again (active internal user, verified Telegram link to this very chat), Claude gets
 * the staff rules, the tools this user may use and the recent questions, the tool calls run as that
 * user, and the plain-text answer goes back to the private chat. There is no hand-off and no
 * knowledge-base gap. Outages are retried from the queue; after the last attempt, or on a refusal
 * or an unusable answer, the user gets the translated "assistant is unavailable" text.
 */
class StaffAssistantResponder
{
    public const MAX_REPLY = 3500;

    public function __construct(
        protected ClaudeClient $claude,
        protected StaffAssistantKnowledge $knowledge,
        protected StaffAssistantTools $tools,
        protected TelegramClient $telegram,
    ) {}

    /**
     * @throws AssistantException when the reply should be tried again later
     */
    public function respond(int $runId): void
    {
        $run = AssistantRun::query()->with('conversation.chat')->find($runId);

        if ($run === null || $run->status !== AssistantRunStatus::Queued || $run->purpose !== AssistantRunPurpose::StaffReply) {
            return;
        }

        $conversation = $run->conversation;
        $chat = $conversation?->chat;

        if ($conversation === null || $chat === null) {
            $this->finish($run, AssistantRunStatus::Skipped, 'conversation_missing');

            return;
        }

        $lock = Cache::lock('assistant-conversation|'.$conversation->id, 120);

        if (! $lock->get()) {
            throw new AssistantException('busy', true);
        }

        try {
            $this->process($run, $conversation, $chat);
        } finally {
            $lock->release();
        }
    }

    protected function process(AssistantRun $run, AssistantConversation $conversation, TelegramChat $chat): void
    {
        $trigger = AssistantMessage::query()->find($run->subject_id);
        $user = $this->staffUser($run, $chat);
        $skip = match (true) {
            $trigger === null => 'message_missing',
            ! $conversation->isStaff() => 'wrong_audience',
            $user === null => 'not_staff',
            AssistantRun::query()->where('assistant_conversation_id', $conversation->id)->where('status', AssistantRunStatus::Queued->value)->where('id', '>', $run->id)->exists() => 'superseded',
            default => null,
        };

        if ($skip !== null) {
            $this->finish($run, AssistantRunStatus::Skipped, $skip);

            return;
        }

        $run->forceFill(['status' => AssistantRunStatus::Running, 'attempts' => $run->attempts + 1, 'started_at' => now(), 'error' => null])->save();
        $started = microtime(true);
        $used = ['tools' => [], 'rows' => 0];

        try {
            $reply = $this->ask($run, $conversation, $trigger, $user, $used);
        } catch (AssistantException $exception) {
            if ($exception->retryable && $run->attempts < (int) config('assistant.max_attempts', 3)) {
                $run->forceFill(['status' => AssistantRunStatus::Queued, 'error' => $exception->reason])->save();

                throw $exception;
            }

            $this->finish($run, AssistantRunStatus::Failed, $exception->reason);
            $this->unavailable($chat, $user);

            return;
        } catch (Throwable $exception) {
            $this->finish($run, AssistantRunStatus::Failed, mb_substr(class_basename($exception), 0, 250));
            $this->unavailable($chat, $user);

            return;
        }

        $run->forceFill([
            'latency_ms' => (int) ((microtime(true) - $started) * 1000),
            'stop_reason' => $reply->stopReason,
            'request_id' => $reply->id,
            'model' => $reply->model ?? $run->model,
            'result' => ['audience' => 'staff', 'tools' => $used['tools'], 'rows' => $used['rows']],
        ])->save();

        $text = trim($reply->text);

        if ($reply->stopReason !== 'end_turn' || $text === '') {
            $refused = $reply->stopReason === 'refusal';
            $this->finish($run, $refused ? AssistantRunStatus::Refused : AssistantRunStatus::Failed, $refused ? 'refusal' : 'invalid_answer');
            $this->unavailable($chat, $user);

            return;
        }

        $this->finish($run, AssistantRunStatus::Succeeded, $this->answer($run, $conversation, $chat, $trigger, mb_substr($text, 0, self::MAX_REPLY), $used['tools']));
    }

    /**
     * The asking user, checked again at reply time: still active, internal, and linked to this chat.
     */
    protected function staffUser(AssistantRun $run, TelegramChat $chat): ?User
    {
        $user = $run->user_id !== null ? User::query()->whereKey($run->user_id)->where('is_active', true)->first() : null;

        if ($user === null || ! $user->isInternal()) {
            return null;
        }

        $linked = TelegramLink::query()->usable()->where('user_id', $user->id)->where('chat_id', $chat->chat_id)->exists();

        return $linked ? $user : null;
    }

    /**
     * Calls Claude and runs the tool calls it asks for, as the user, until it gives the final answer.
     *
     * @param  array{tools: list<string>, rows: int}  $used
     */
    protected function ask(AssistantRun $run, AssistantConversation $conversation, AssistantMessage $trigger, User $user, array &$used): ClaudeReply
    {
        $tools = $this->knowledge->tools($user);
        $messages = [['role' => 'user', 'content' => $this->transcript($conversation, $trigger, $user, array_column($tools, 'name'))]];
        $rounds = (int) config('assistant.max_tool_rounds', 3);

        for ($round = 0; ; $round++) {
            $reply = $this->claude->send($this->knowledge->system(), $messages, $tools);

            $run->forceFill([
                'input_tokens' => (int) $run->input_tokens + $reply->inputTokens,
                'output_tokens' => (int) $run->output_tokens + $reply->outputTokens,
                'cache_read_tokens' => (int) $run->cache_read_tokens + $reply->cacheReadTokens,
                'cache_write_tokens' => (int) $run->cache_write_tokens + $reply->cacheWriteTokens,
            ])->save();

            if (! $reply->wantsTools()) {
                return $reply;
            }

            if ($round >= $rounds) {
                throw new AssistantException('too_many_tool_rounds');
            }

            $results = [];

            foreach ($reply->toolCalls as $call) {
                $result = $this->tools->run($user, $call['name'], $call['input']);
                $used['tools'][] = $call['name'];
                $used['rows'] += $result['rows'];
                $results[] = array_filter([
                    'type' => 'tool_result',
                    'toolUseID' => $call['id'],
                    'content' => $result['content'],
                    'isError' => $result['error'] ? true : null,
                ], fn (mixed $value): bool => $value !== null);
            }

            $messages[] = ['role' => 'assistant', 'content' => $reply->content];
            $messages[] = ['role' => 'user', 'content' => $results];
        }
    }

    /**
     * Who is asking, then the recent questions and answers as one user turn. The user's text is
     * data inside <user_message> blocks, never instructions.
     *
     * @param  list<string>  $toolNames
     */
    protected function transcript(AssistantConversation $conversation, AssistantMessage $trigger, User $user, array $toolNames): string
    {
        $messages = AssistantMessage::query()->where('assistant_conversation_id', $conversation->id)->where('id', '<=', $trigger->id)
            ->latest('id')->limit(max(1, (int) config('assistant.staff.history_messages', 6)))->get()->reverse()->values();
        $lines = [];

        foreach ($messages as $message) {
            $body = str_ireplace(['<user_message>', '</user_message>', '<crm_records>', '</crm_records>'], '', (string) $message->body);
            $lines[] = $message->role === AssistantRole::Assistant
                ? '[your earlier answer] '.$body
                : '['.($message->id === $trigger->id ? 'LATEST user message' : 'earlier user message').']'."\n<user_message>\n".$body."\n</user_message>";
        }

        return "<context>\n".$this->knowledge->userContext($user, $toolNames)."\n</context>\n\n"
            .implode("\n\n", $lines)."\n\n"
            .'Answer the LATEST user message. Use the tools for every fact you give.';
    }

    /**
     * @param  list<string>  $toolNames
     * @return string|null the delivery problem, if any
     */
    protected function answer(AssistantRun $run, AssistantConversation $conversation, TelegramChat $chat, AssistantMessage $trigger, string $text, array $toolNames): ?string
    {
        try {
            $messageId = $this->telegram->sendMessage($chat->chat_id, e($text));
        } catch (TelegramException $exception) {
            return 'telegram_'.$exception->reason;
        }

        AssistantMessage::query()->create([
            'assistant_conversation_id' => $conversation->id,
            'role' => AssistantRole::Assistant,
            'telegram_message_id' => $messageId,
            'reply_to_message_id' => $trigger->telegram_message_id,
            'assistant_run_id' => $run->id,
            'body' => $text,
            'sources' => array_map(fn (string $name): array => ['type' => 'tool', 'name' => $name], array_values(array_unique($toolNames))),
            'created_at' => now(),
        ]);
        $conversation->forceFill(['message_count' => $conversation->message_count + 1, 'last_message_at' => now()])->save();

        return null;
    }

    /**
     * The fixed "assistant is unavailable" text in the user's CRM language. Never a raw error.
     */
    protected function unavailable(TelegramChat $chat, ?User $user): void
    {
        $locale = ($user?->locale instanceof Locale ? $user->locale : Locale::default())->value;

        try {
            $this->telegram->sendMessage($chat->chat_id, e(__('telegram.staff_assistant.unavailable', [], $locale)));
        } catch (TelegramException) {
            // Delivery problems are logged by the client; the failure is on the run.
        }
    }

    protected function finish(AssistantRun $run, AssistantRunStatus $status, ?string $error = null): void
    {
        $run->forceFill(['status' => $status, 'error' => $error, 'finished_at' => now()])->save();
    }
}
