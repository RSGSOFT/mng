<?php

namespace App\Enums;

/**
 * Registration of a person who writes to the bot directly: language first, then a phone number
 * shared from Telegram that matches a known contact. Only `registered` people may chat privately.
 */
enum TelegramRegistrationState: string
{
    case None = 'none';
    case AwaitingLanguage = 'awaiting_language';
    case AwaitingPhone = 'awaiting_phone';
    case Registered = 'registered';
}
