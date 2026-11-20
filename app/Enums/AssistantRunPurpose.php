<?php

namespace App\Enums;

/**
 * Why the Claude API was called: a chat answer to an outside person (customer assistant), a chat
 * answer to one of our own users (staff assistant, Spec 03 section 25), advice on an offer for a
 * POS request, or a knowledge-base draft written from an unanswered question. The purpose is also
 * the audience of a chat run: `chat_reply` = customer, `staff_reply` = staff.
 */
enum AssistantRunPurpose: string
{
    case ChatReply = 'chat_reply';
    case StaffReply = 'staff_reply';
    case OfferAdvice = 'offer_advice';
    case KbDraft = 'kb_draft';
}
