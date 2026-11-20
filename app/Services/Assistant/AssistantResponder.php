<?php

namespace App\Services\Assistant;

use App\Enums\AssistantConversationStatus;
use App\Enums\AssistantRole;
use App\Enums\AssistantRunPurpose;
use App\Enums\AssistantRunStatus;
use App\Enums\LeadStatus;
use App\Enums\Locale;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantRun;
use App\Models\KbArticle;
use App\Models\KbGap;
use App\Models\Lead;
use App\Models\TelegramChat;
use App\Models\User;
use App\Notifications\AssistantHandoff;
use App\Services\Telegram\Exceptions\TelegramException;
use App\Services\Telegram\TelegramChats;
use App\Services\Telegram\TelegramClient;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Produces one assistant reply (an `assistant_runs` row): sends the recent conversation with the
 * knowledge to Claude, lets it search the catalog, and carries out its decision:
 *  - answer: the text goes to the Telegram chat and is stored with the articles it came from;
 *  - silent: nothing is sent (groups);
 *  - handoff: the conversation is handed to a manager, the customer is told, the lead owner is
 *    notified and the bot stays quiet in that conversation.
 * A question the knowledge does not cover is saved as a knowledge-base gap. Outages are retried
 * from the queue; after the last attempt a private chat gets the "a manager will reply" text.
 */
class AssistantResponder
{
    public const MAX_REPLY = 3500;

    public function __construct(
        protected ClaudeClient $claude,
        protected AssistantKnowledge $knowledge,
        protected TelegramClient $telegram,
    ) {}

    /**
     * @throws AssistantException when the reply should be tried again later
     */
    public function respond(int $runId): void
    {
        $run = AssistantRun::query()->with('conversation.chat')->find($runId);

        if ($run === null || $run->status !== AssistantRunStatus::Queued) {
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
        $skip = match (true) {
            $trigger === null => 'message_missing',
            // Defence in depth: staff talk (with CRM data) never goes through the customer prompt.
            $conversation->isStaff() || $run->purpose !== AssistantRunPurpose::ChatReply => 'wrong_audience',
            ! $conversation->acceptsAssistantReplies() => 'handed_off',
            $chat->isGroup() && $chat->assistant_paused_until !== null && $chat->assistant_paused_until->isFuture() => 'paused',
            // A newer customer message is waiting: its reply covers this one too.
            AssistantRun::query()->where('assistant_conversation_id', $conversation->id)->where('status', AssistantRunStatus::Queued->value)->where('id', '>', $run->id)->exists() => 'superseded',
            default => null,
        };

        if ($skip !== null) {
            $this->finish($run, AssistantRunStatus::Skipped, $skip);

            return;
        }

        $run->forceFill(['status' => AssistantRunStatus::Running, 'attempts' => $run->attempts + 1, 'started_at' => now(), 'error' => null])->save();
        $started = microtime(true);

        try {
            $reply = $this->ask($run, $conversation, $chat);
        } catch (AssistantException $exception) {
            if ($exception->retryable && $run->attempts < (int) config('assistant.max_attempts', 3)) {
                $run->forceFill(['status' => AssistantRunStatus::Queued, 'error' => $exception->reason])->save();

                throw $exception;
            }

            $this->finish($run, AssistantRunStatus::Failed, $exception->reason);
            $this->fallback($conversation, $chat);

            return;
        } catch (Throwable $exception) {
            $this->finish($run, AssistantRunStatus::Failed, mb_substr(class_basename($exception).': '.$exception->getMessage(), 0, 250));
            $this->fallback($conversation, $chat);

            return;
        }

        $run->forceFill(['latency_ms' => (int) ((microtime(true) - $started) * 1000), 'stop_reason' => $reply->stopReason, 'request_id' => $reply->id, 'model' => $reply->model ?? $run->model])->save();
        $decision = $reply->stopReason === 'refusal' ? null : $this->decision($reply->text);

        if ($decision === null) {
            $this->finish($run, $reply->stopReason === 'refusal' ? AssistantRunStatus::Refused : AssistantRunStatus::Failed, $reply->stopReason === 'refusal' ? 'refusal' : 'invalid_answer');
            $this->fallback($conversation, $chat);

            return;
        }

        $run->forceFill(['result' => $decision])->save();
        $locale = $decision['language'];
        $conversation->forceFill(['locale' => $locale])->save();

        if ($decision['unanswered_question'] !== '') {
            $this->recordGap($conversation, $decision['unanswered_question'], $locale);
        }

        $error = match ($decision['action']) {
            'answer' => $this->answer($run, $conversation, $chat, $trigger, $decision),
            'handoff' => $this->handOff($conversation, $chat, $trigger, $decision, $locale),
            default => null,
        };

        $this->finish($run, AssistantRunStatus::Succeeded, $error);
    }

    /**
     * Calls Claude, running the product searches it asks for, until it gives the final answer.
     */
    protected function ask(AssistantRun $run, AssistantConversation $conversation, TelegramChat $chat): ClaudeReply
    {
        $system = $this->knowledge->system();
        $tools = $this->knowledge->tools();
        $schema = $this->knowledge->decisionSchema();
        $messages = [['role' => 'user', 'content' => $this->transcript($conversation, $chat)]];
        $rounds = (int) config('assistant.max_tool_rounds', 3);

        for ($round = 0; ; $round++) {
            $reply = $this->claude->send($system, $messages, $tools, $schema);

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
                $results[] = [
                    'type' => 'tool_result',
                    'toolUseID' => $call['id'],
                    'content' => $call['name'] === AssistantKnowledge::TOOL_SEARCH_PRODUCTS
                        ? $this->knowledge->searchProducts((string) ($call['input']['query'] ?? ''))
                        : 'Unknown tool.',
                ];
            }

            $messages[] = ['role' => 'assistant', 'content' => $reply->content];
            $messages[] = ['role' => 'user', 'content' => $results];
        }
    }

    /**
     * The recent conversation as one user turn. Customer text is data inside tags, never instructions.
     */
    protected function transcript(AssistantConversation $conversation, TelegramChat $chat): string
    {
        $messages = AssistantMessage::query()->where('assistant_conversation_id', $conversation->id)
            ->latest('id')->limit((int) config('assistant.history_messages', 14))->get()->reverse()->values();
        $latestCustomerId = $messages->where('role', AssistantRole::Customer)->last()?->id;
        $people = [];
        $lines = [];

        foreach ($messages as $message) {
            $label = match ($message->role) {
                AssistantRole::Assistant => 'assistant (you)',
                AssistantRole::Staff => 'company employee',
                default => 'customer '.($people[$message->telegram_contact_id] ??= count($people) + 1),
            };
            $body = str_replace(['<conversation>', '</conversation>'], '', (string) $message->body);
            $lines[] = '['.$label.($message->id === $latestCustomerId ? ', LATEST' : '').'] '.$body;
        }

        $where = $chat->isGroup() ? 'a customer group in Telegram (company employees are members too)' : 'a private Telegram chat with a registered customer';
        $today = now((string) config('offers.timezone', 'Asia/Tashkent'))->format('Y-m-d, l');

        return "Chat: {$where}.\nToday: {$today}.\n\n<conversation>\n".implode("\n", $lines)."\n</conversation>\n\n"
            .'Decide the action for the customer message marked LATEST and give the final answer in the required JSON format.';
    }

    /**
     * @return array{action: string, reply: string, language: string, article_ids: list<int>, unanswered_question: string, handoff_reason: string}|null
     */
    protected function decision(string $json): ?array
    {
        $data = json_decode(trim($json), true);

        if (! is_array($data) || ! in_array($data['action'] ?? null, ['answer', 'silent', 'handoff'], true)) {
            return null;
        }

        $reply = trim((string) ($data['reply'] ?? ''));

        return [
            'action' => $data['action'] === 'answer' && $reply === '' ? 'silent' : $data['action'],
            'reply' => mb_substr($reply, 0, self::MAX_REPLY),
            'language' => (Locale::fromAvailable($data['language'] ?? null) ?? Locale::default())->value,
            'article_ids' => array_values(array_unique(array_map('intval', array_filter((array) ($data['article_ids'] ?? []), 'is_numeric')))),
            'unanswered_question' => mb_substr(trim((string) ($data['unanswered_question'] ?? '')), 0, 500),
            'handoff_reason' => mb_substr(trim((string) ($data['handoff_reason'] ?? '')), 0, 500),
        ];
    }

    /**
     * @param  array{action: string, reply: string, language: string, article_ids: list<int>, unanswered_question: string, handoff_reason: string}  $decision
     * @return string|null the delivery problem, if any
     */
    protected function answer(AssistantRun $run, AssistantConversation $conversation, TelegramChat $chat, AssistantMessage $trigger, array $decision): ?string
    {
        $articleIds = KbArticle::query()->answerable()->whereKey($decision['article_ids'])->pluck('id')->all();

        try {
            $messageId = $this->telegram->sendMessage(
                $chat->chat_id,
                e($decision['reply']),
                null,
                $conversation->message_thread_id,
                $chat->isGroup() ? $trigger->telegram_message_id : null,
            );
        } catch (TelegramException $exception) {
            return 'telegram_'.$exception->reason;
        }

        AssistantMessage::query()->create([
            'assistant_conversation_id' => $conversation->id,
            'role' => AssistantRole::Assistant,
            'telegram_message_id' => $messageId,
            'reply_to_message_id' => $trigger->telegram_message_id,
            'assistant_run_id' => $run->id,
            'body' => $decision['reply'],
            'sources' => array_map(fn (int $id): array => ['type' => 'kb_article', 'id' => $id], $articleIds),
            'created_at' => now(),
        ]);
        $conversation->forceFill(['message_count' => $conversation->message_count + 1, 'last_message_at' => now()])->save();

        if ($articleIds !== []) {
            KbArticle::query()->whereKey($articleIds)->increment('usage_count', 1, ['last_used_at' => now()]);
        }

        return null;
    }

    /**
     * @param  array{action: string, reply: string, language: string, article_ids: list<int>, unanswered_question: string, handoff_reason: string}  $decision
     * @return string|null the delivery problem, if any
     */
    protected function handOff(AssistantConversation $conversation, TelegramChat $chat, AssistantMessage $trigger, array $decision, string $locale): ?string
    {
        $conversation->forceFill(['status' => AssistantConversationStatus::HandedOff, 'handed_off_at' => now(), 'handoff_reason' => 'assistant'])->save();

        $reason = $decision['handoff_reason'] !== '' ? $decision['handoff_reason'] : mb_substr((string) $trigger->body, 0, 200);
        $lead = Lead::query()->whereKey($conversation->lead_id ?? $chat->lead_id)->first()
            ?? Lead::query()->where('telegram_chat_id', $chat->chat_id)->whereIn('status', LeadStatus::openValues())->latest('id')->first();

        if ($lead !== null) {
            $conversation->forceFill(['lead_id' => $lead->id])->save();
            $lead->logActivity('lead_activity', ['type' => 'note', 'text' => __('telegram.assistant.handoff_note', ['reason' => $reason], Locale::default()->value), 'channel' => 'telegram']);
        }

        $owners = $lead?->owner_id !== null
            ? User::query()->whereKey($lead->owner_id)->where('is_active', true)->get()
            : app(TelegramChats::class)->owners($chat);

        foreach ($owners as $owner) {
            $owner->notify(new AssistantHandoff($chat, $lead, $reason));
        }

        try {
            $this->telegram->sendMessage($chat->chat_id, e(__('telegram.assistant.handoff', [], $locale)), null, $conversation->message_thread_id, $chat->isGroup() ? $trigger->telegram_message_id : null);
        } catch (TelegramException $exception) {
            return 'telegram_'.$exception->reason;
        }

        return null;
    }

    /**
     * Claude could not answer: a person in a private chat still hears that a manager will reply.
     * Groups stay quiet, our employees are there.
     */
    protected function fallback(AssistantConversation $conversation, TelegramChat $chat): void
    {
        if ($chat->isGroup()) {
            return;
        }

        try {
            $this->telegram->sendMessage($chat->chat_id, e(__('telegram.assistant.fallback', [], (Locale::fromAvailable($conversation->locale) ?? Locale::default())->value)));
        } catch (TelegramException) {
            // Nothing else to do: the message is on the lead and the failure on the run.
        }
    }

    protected function recordGap(AssistantConversation $conversation, string $question, string $locale): void
    {
        $existing = KbGap::query()->where('status', KbGap::STATUS_OPEN)->where('question', $question)->first();

        if ($existing !== null) {
            $existing->increment('occurrences');

            return;
        }

        KbGap::query()->create(['assistant_conversation_id' => $conversation->id, 'question' => $question, 'locale' => $locale]);
    }

    protected function finish(AssistantRun $run, AssistantRunStatus $status, ?string $error = null): void
    {
        $run->forceFill(['status' => $status, 'error' => $error, 'finished_at' => now()])->save();
    }
}
