<?php

namespace App\Enums;

/**
 * Who wrote a stored assistant message: the outside person, the bot, or one of our employees
 * (kept as context; the bot never answers an employee in a group).
 */
enum AssistantRole: string
{
    case Customer = 'customer';
    case Assistant = 'assistant';
    case Staff = 'staff';
}
