<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Lead;
use App\Models\TelegramChat;

/**
 * The Telegram assistant handed a conversation over to a person: the lead owner (or the owner of
 * the group's customer) should answer in Telegram. Follows the `lead_created` preferences.
 */
class AssistantHandoff extends CrmNotification
{
    public function __construct(public TelegramChat $chat, public ?Lead $lead, public string $reason) {}

    public function event(): NotificationEvent
    {
        return NotificationEvent::LeadCreated;
    }

    public function messageKey(): string
    {
        return 'assistant_handoff';
    }

    protected function params(string $locale): array
    {
        return ['chat' => $this->chat->displayName(), 'number' => $this->lead?->number ?? '—', 'reason' => $this->reason];
    }

    protected function path(): string
    {
        return $this->lead !== null ? route('leads.show', $this->lead, false) : route('telegram.chats', [], false);
    }
}
