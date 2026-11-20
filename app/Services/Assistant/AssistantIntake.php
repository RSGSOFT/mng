<?php

namespace App\Services\Assistant;

use App\Enums\AssistantConversationStatus;
use App\Enums\AssistantRole;
use App\Enums\AssistantRunPurpose;
use App\Enums\AssistantRunStatus;
use App\Enums\Locale;
use App\Enums\TelegramChatPurpose;
use App\Jobs\GenerateAssistantReply;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantRun;
use App\Models\TelegramChat;
use App\Models\TelegramContact;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Entry of Telegram messages into the assistant. Keeps the conversation (customer, assistant
 * and employee messages with their text) and decides whether Claude is asked for a reply:
 *  - groups: only where the assistant is switched on for the chat, only for people who are not
 *    our employees; an employee writing pauses the assistant in that group for a while;
 *  - private chats: only for registered people (TelegramRegistration);
 *  - private chats of linked staff users: the staff assistant (staffMessage, Spec 03 section 25).
 * The reply itself is produced after the webhook has answered (GenerateAssistantReply).
 */
class AssistantIntake
{
    public const MAX_BODY = 4000;

    public function __construct(protected ClaudeClient $claude, protected TelegramClient $telegram) {}

    public function enabled(): bool
    {
        return AssistantSettings::enabled() && $this->claude->configured();
    }

    /** The assistant is switched on for this customer group. */
    public function coversGroup(?TelegramChat $chat): bool
    {
        return $chat !== null && $this->enabled() && $chat->isGroup() && $chat->assistant_enabled
            && $chat->purpose === TelegramChatPurpose::Customer;
    }

    /**
     * A new text message in a customer group. True when a reply was requested from Claude.
     *
     * @param  array<string, mixed>  $message
     */
    public function groupMessage(TelegramChat $chat, TelegramContact $sender, array $message): bool
    {
        $text = $this->text($message);

        if (! $this->coversGroup($chat) || $text === '' || $sender->is_bot) {
            return false;
        }

        $threadId = isset($message['message_thread_id']) && (bool) ($message['is_topic_message'] ?? false) ? (int) $message['message_thread_id'] : null;
        $conversation = $this->conversation($chat, $threadId, null);

        if ($sender->isEmployee()) {
            $this->record($conversation, AssistantRole::Staff, $sender, $message, $text);
            $chat->forceFill(['assistant_paused_until' => now()->addMinutes(AssistantSettings::pauseAfterStaffMinutes())])->save();

            return false;
        }

        $stored = $this->record($conversation, AssistantRole::Customer, $sender, $message, $text);

        if ($sender->assistant_blocked_at !== null || ! $conversation->acceptsAssistantReplies() || $this->paused($chat)) {
            return false;
        }

        if (AssistantSettings::groupTrigger() === 'mention' && ! $this->addressedToBot($message, $text)) {
            return false;
        }

        $key = 'assistant-group|'.$chat->id;

        if (RateLimiter::tooManyAttempts($key, (int) config('assistant.group.rate_per_hour', 40))) {
            return false;
        }

        RateLimiter::hit($key, 3600);

        return $this->requestReply($conversation, $stored);
    }

    /**
     * A text message of a registered person in a private chat. True when a reply was requested.
     *
     * @param  array<string, mixed>  $message
     */
    public function privateMessage(TelegramChat $chat, TelegramContact $sender, array $message): bool
    {
        $text = $this->text($message);

        if (! $this->enabled() || $text === '' || ! $sender->mayChatPrivately()) {
            return false;
        }

        $conversation = $this->conversation($chat, null, $sender);
        $stored = $this->record($conversation, AssistantRole::Customer, $sender, $message, $text);

        return $conversation->acceptsAssistantReplies() && $this->requestReply($conversation, $stored);
    }

    public function paused(TelegramChat $chat): bool
    {
        return $chat->assistant_paused_until !== null && $chat->assistant_paused_until->isFuture();
    }

    /**
     * The running conversation of a chat (topic), or a new one after the idle period.
     */
    protected function conversation(TelegramChat $chat, ?int $threadId, ?TelegramContact $person): AssistantConversation
    {
        $conversation = AssistantConversation::query()
            ->forCustomers()
            ->where('telegram_chat_id', $chat->id)
            ->where(fn ($query) => $threadId === null ? $query->whereNull('message_thread_id') : $query->where('message_thread_id', $threadId))
            ->whereIn('status', [AssistantConversationStatus::Open->value, AssistantConversationStatus::HandedOff->value])
            ->latest('id')->first();

        $idleSince = now()->subHours((int) config('assistant.conversation_idle_hours', 6));

        if ($conversation !== null && ($conversation->last_message_at ?? $conversation->created_at) < $idleSince) {
            $conversation->forceFill(['status' => AssistantConversationStatus::Closed, 'closed_at' => now()])->save();
            $conversation = null;
        }

        return $conversation ?? AssistantConversation::query()->create([
            'telegram_chat_id' => $chat->id,
            'message_thread_id' => $threadId,
            'telegram_contact_id' => $person?->id,
            'customer_id' => $chat->customer_id ?? $person?->contact?->partner_id,
            'lead_id' => $chat->lead_id,
            'locale' => $person?->locale ?? $chat->assistant_locale,
            'last_message_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function record(AssistantConversation $conversation, AssistantRole $role, TelegramContact $sender, array $message, string $text, ?User $user = null): AssistantMessage
    {
        $stored = AssistantMessage::query()->create([
            'assistant_conversation_id' => $conversation->id,
            'role' => $role,
            'telegram_message_id' => isset($message['message_id']) ? (int) $message['message_id'] : null,
            'reply_to_message_id' => data_get($message, 'reply_to_message.message_id') !== null ? (int) data_get($message, 'reply_to_message.message_id') : null,
            'telegram_contact_id' => $sender->id,
            'user_id' => $role === AssistantRole::Staff ? ($user?->id ?? $sender->user_id) : null,
            'body' => $text,
            'created_at' => now(),
        ]);

        $conversation->forceFill(['message_count' => $conversation->message_count + 1, 'last_message_at' => now()])->save();

        return $stored;
    }

    /**
     * A private message of an active internal user with a verified link (Spec 03 section 25).
     * requested = a reply is on its way; limited = the user's hourly or daily quota is used up;
     * unavailable = the API is not configured or the daily spend guard is reached; ignored = no text.
     * The caller tells the user in the last three cases. The message text is stored on the staff
     * conversation (for follow-up questions) and never logged.
     *
     * @param  array<string, mixed>  $message
     * @return 'requested'|'limited'|'unavailable'|'ignored'
     */
    public function staffMessage(TelegramChat $chat, TelegramContact $sender, User $user, array $message): string
    {
        $text = $this->text($message);

        if ($text === '') {
            return 'ignored';
        }

        if (! $this->enabled()) {
            return 'unavailable';
        }

        $hourKey = 'assistant-staff-hour|'.$user->id;
        $dayKey = 'assistant-staff-day|'.$user->id;

        if (RateLimiter::tooManyAttempts($hourKey, AssistantSettings::staffRatePerHour())
            || RateLimiter::tooManyAttempts($dayKey, AssistantSettings::staffRatePerDay())) {
            return 'limited';
        }

        RateLimiter::hit($hourKey, 3600);
        RateLimiter::hit($dayKey, 86400);

        $conversation = $this->staffConversation($chat, $sender, $user);
        $stored = $this->record($conversation, AssistantRole::Staff, $sender, $message, $text, $user);

        return $this->requestReply($conversation, $stored, AssistantRunPurpose::StaffReply, $user) ? 'requested' : 'unavailable';
    }

    /** Staff assistant answers linked staff users in private chats (config + API key). */
    public function staffEnabled(): bool
    {
        return AssistantSettings::staffEnabled();
    }

    /**
     * The running staff conversation of this user in this chat, or a new one after the idle period
     * or when the chat now belongs to another user.
     */
    protected function staffConversation(TelegramChat $chat, TelegramContact $sender, User $user): AssistantConversation
    {
        $conversation = AssistantConversation::query()
            ->where('telegram_chat_id', $chat->id)
            ->where('topic', AssistantConversation::TOPIC_STAFF)
            ->where('status', AssistantConversationStatus::Open->value)
            ->latest('id')->first();

        $idleSince = now()->subHours((int) config('assistant.conversation_idle_hours', 6));
        $otherUser = $conversation !== null && AssistantMessage::query()->where('assistant_conversation_id', $conversation->id)
            ->where('role', AssistantRole::Staff->value)->where('user_id', '!=', $user->id)->exists();

        if ($conversation !== null && ($otherUser || ($conversation->last_message_at ?? $conversation->created_at) < $idleSince)) {
            $conversation->forceFill(['status' => AssistantConversationStatus::Closed, 'closed_at' => now()])->save();
            $conversation = null;
        }

        return $conversation ?? AssistantConversation::query()->create([
            'telegram_chat_id' => $chat->id,
            'telegram_contact_id' => $sender->id,
            'topic' => AssistantConversation::TOPIC_STAFF,
            'locale' => $user->locale instanceof Locale ? $user->locale->value : null,
            'last_message_at' => now(),
        ]);
    }

    /** Runs of this purpose since the start of today (the window of the daily limits). */
    public static function runsToday(AssistantRunPurpose $purpose): int
    {
        return AssistantRun::query()->where('purpose', $purpose->value)->where('created_at', '>=', now()->startOfDay())->count();
    }

    protected function requestReply(AssistantConversation $conversation, AssistantMessage $trigger, AssistantRunPurpose $purpose = AssistantRunPurpose::ChatReply, ?User $user = null): bool
    {
        // Each audience has its own daily spend guard: staff questions never use up the customer budget.
        $limit = $purpose === AssistantRunPurpose::StaffReply ? AssistantSettings::staffDailyRunsLimit() : AssistantSettings::dailyRunsLimit();

        if (self::runsToday($purpose) >= $limit) {
            return false;
        }

        $run = AssistantRun::query()->create([
            'purpose' => $purpose,
            'assistant_conversation_id' => $conversation->id,
            'subject_type' => 'assistant_message',
            'subject_id' => $trigger->id,
            'user_id' => $user?->id,
            'status' => AssistantRunStatus::Queued,
            'model' => $this->claude->model(),
            'attempts' => 0,
        ]);

        GenerateAssistantReply::dispatchAfterResponse($run->id);

        return true;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function addressedToBot(array $message, string $text): bool
    {
        $bot = ltrim((string) $this->telegram->botUsername(), '@');

        if ($bot === '') {
            return false;
        }

        return mb_stripos($text, '@'.$bot) !== false
            || mb_strtolower((string) data_get($message, 'reply_to_message.from.username')) === mb_strtolower($bot);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function text(array $message): string
    {
        return mb_substr(trim((string) ($message['text'] ?? $message['caption'] ?? '')), 0, self::MAX_BODY);
    }
}
