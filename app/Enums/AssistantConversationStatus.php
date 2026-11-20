<?php

namespace App\Enums;

/**
 * Telegram assistant conversation: the bot answers while open; after a hand-off a person answers
 * and the bot stays silent until the conversation is closed or reopened.
 */
enum AssistantConversationStatus: string
{
    case Open = 'open';
    case HandedOff = 'handed_off';
    case Closed = 'closed';
}
