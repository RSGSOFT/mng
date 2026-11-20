<?php

/*
|--------------------------------------------------------------------------
| Telegram assistant (Claude API)
|--------------------------------------------------------------------------
|
| The assistant answers customers in Telegram from the knowledge base, the public company
| directory and the product catalog. It works only while ANTHROPIC_API_KEY is set. In groups it
| is switched on chat by chat (Telegram chats list); in private chats it answers registered
| people only (language + phone number).
|
| An administrator can override these in AI assistant > Settings (a `settings` row with the same
| key wins): enabled, share_prices, daily_runs_limit, group.trigger, group.pause_after_staff_minutes,
| private.require_known_phone, staff.enabled, staff.daily_runs_limit, staff.rate_per_hour and
| staff.rate_per_day, drafts.daily_limit and drafts.per_user_per_hour. Code reads them only
| through App\Services\Assistant\AssistantSettings.
|
*/

return [

    'enabled' => (bool) env('ASSISTANT_ENABLED', true),

    /* Thinking depth: low, medium, high. Null leaves the model default (needed for models without effort). */
    'effort' => env('ASSISTANT_EFFORT', 'low'),

    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 4000),

    /* Seconds for one Claude API request; the reply is generated right after the webhook answer. */
    'timeout' => (int) env('ASSISTANT_TIMEOUT', 25),

    /* Attempts per reply before the customer gets the "a manager will answer" fallback. */
    'max_attempts' => 3,

    /* Product searches Claude may run for one reply. */
    'max_tool_rounds' => 3,

    /* Messages of the conversation sent with each request, newest last. */
    'history_messages' => (int) env('ASSISTANT_HISTORY_MESSAGES', 14),

    /* A chat silent for this many hours starts a new conversation (and ends a hand-off). */
    'conversation_idle_hours' => (int) env('ASSISTANT_CONVERSATION_IDLE_HOURS', 6),

    /* Knowledge-base text sent with each request, in characters; the most used articles go first. */
    'knowledge_max_chars' => (int) env('ASSISTANT_KNOWLEDGE_MAX_CHARS', 120000),

    /* May the assistant tell sale prices from the catalog. Stock is never told. */
    'share_prices' => (bool) env('ASSISTANT_SHARE_PRICES', false),

    /* Spend guard: Claude replies to customers per day over all chats (staff replies have their own). */
    'daily_runs_limit' => (int) env('ASSISTANT_DAILY_RUNS_LIMIT', 1500),

    'group' => [
        /* all = every customer message is considered; mention = only @bot mentions and replies to the bot. */
        'trigger' => env('ASSISTANT_GROUP_TRIGGER', 'all'),

        /* After one of our employees writes in a group the assistant keeps quiet for this long. */
        'pause_after_staff_minutes' => (int) env('ASSISTANT_PAUSE_AFTER_STAFF_MINUTES', 30),

        /* Replies considered per group and hour. */
        'rate_per_hour' => (int) env('ASSISTANT_GROUP_RATE_PER_HOUR', 40),
    ],

    'private' => [
        /* true = the shared phone must be known in the CRM (contact, customer or lead); others get a manager. */
        'require_known_phone' => (bool) env('ASSISTANT_REQUIRE_KNOWN_PHONE', true),
    ],

    /*
    | "Draft with AI" for the knowledge base (Spec 03 section 25.11): one article in uz, ru and en,
    | saved as drafts for a person to check. Runs on the queue with its own longer limits; does not
    | count against the customer or staff reply limits.
    */
    'drafts' => [
        /* Drafts per day over all users, and per user and hour (both editable in AI assistant > Settings). */
        'daily_limit' => (int) env('ASSISTANT_DRAFTS_DAILY_LIMIT', 30),
        'per_user_per_hour' => (int) env('ASSISTANT_DRAFTS_PER_USER_PER_HOUR', 10),

        /* medium: careful writing in three languages without the cost of high. */
        'effort' => env('ASSISTANT_DRAFTS_EFFORT', 'medium'),

        /* Thinking plus three short articles. */
        'max_tokens' => (int) env('ASSISTANT_DRAFTS_MAX_TOKENS', 12000),

        /* Seconds for the one Claude API request of a draft (a queued job, not a web request). */
        'timeout' => (int) env('ASSISTANT_DRAFTS_TIMEOUT', 120),
    ],

    /*
    | Staff assistant (Spec 03 section 25): our own users ask about CRM data in a private chat with
    | the bot. Only active internal users with a verified Telegram link. Read-only tools that run as
    | the asking user. Its runs have their own daily limit.
    */
    'staff' => [
        'enabled' => (bool) env('ASSISTANT_STAFF_ENABLED', true),

        /* Spend guard: staff replies per day over all staff users. */
        'daily_runs_limit' => (int) env('ASSISTANT_STAFF_DAILY_RUNS_LIMIT', 300),

        /* Staff conversations (with CRM data in the text) are deleted this many days after their last message. */
        'retention_days' => (int) env('ASSISTANT_STAFF_RETENTION_DAYS', 30),

        /* Questions per user. */
        'rate_per_hour' => (int) env('ASSISTANT_STAFF_RATE_PER_HOUR', 30),
        'rate_per_day' => (int) env('ASSISTANT_STAFF_RATE_PER_DAY', 120),

        /* Earlier questions and answers sent with each request (follow-up questions). */
        'history_messages' => (int) env('ASSISTANT_STAFF_HISTORY_MESSAGES', 6),

        /* Records per tool result. */
        'max_rows' => 10,
    ],

];
