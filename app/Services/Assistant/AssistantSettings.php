<?php

namespace App\Services\Assistant;

use App\Support\BusinessSettings;

/**
 * The one place that reads the assistant switches an administrator may change (AI assistant >
 * Settings, Spec 03 section 25.6). A `settings` row with the same key as the config option wins
 * over config/assistant.php (BusinessSettings); without a row the .env / config value applies.
 * The API key and the model stay in .env only.
 */
final class AssistantSettings
{
    public const ENABLED = 'assistant.enabled';

    public const STAFF_ENABLED = 'assistant.staff.enabled';

    public const SHARE_PRICES = 'assistant.share_prices';

    public const GROUP_TRIGGER = 'assistant.group.trigger';

    public const REQUIRE_KNOWN_PHONE = 'assistant.private.require_known_phone';

    public const PAUSE_AFTER_STAFF_MINUTES = 'assistant.group.pause_after_staff_minutes';

    public const DAILY_RUNS_LIMIT = 'assistant.daily_runs_limit';

    public const STAFF_DAILY_RUNS_LIMIT = 'assistant.staff.daily_runs_limit';

    public const STAFF_RATE_PER_HOUR = 'assistant.staff.rate_per_hour';

    public const STAFF_RATE_PER_DAY = 'assistant.staff.rate_per_day';

    public const DRAFTS_DAILY_LIMIT = 'assistant.drafts.daily_limit';

    public const DRAFTS_PER_USER_PER_HOUR = 'assistant.drafts.per_user_per_hour';

    public const GROUP_TRIGGERS = ['all', 'mention'];

    /** Every key the settings page may store. */
    public const KEYS = [
        self::ENABLED, self::STAFF_ENABLED, self::SHARE_PRICES, self::GROUP_TRIGGER, self::REQUIRE_KNOWN_PHONE,
        self::PAUSE_AFTER_STAFF_MINUTES, self::DAILY_RUNS_LIMIT, self::STAFF_DAILY_RUNS_LIMIT, self::STAFF_RATE_PER_HOUR, self::STAFF_RATE_PER_DAY,
        self::DRAFTS_DAILY_LIMIT, self::DRAFTS_PER_USER_PER_HOUR,
    ];

    /** Knowledge-base drafts per day over all users. */
    public static function draftsDailyLimit(): int
    {
        return max(0, BusinessSettings::int(self::DRAFTS_DAILY_LIMIT));
    }

    /** Knowledge-base drafts per user and hour. */
    public static function draftsPerUserPerHour(): int
    {
        return max(1, BusinessSettings::int(self::DRAFTS_PER_USER_PER_HOUR));
    }

    /**
     * Per-call options of a draft request (config only).
     *
     * @return array{timeout: int, max_tokens: int, effort: string|null}
     */
    public static function draftOptions(): array
    {
        return [
            'timeout' => max(10, (int) config('assistant.drafts.timeout', 120)),
            'max_tokens' => max(2000, (int) config('assistant.drafts.max_tokens', 12000)),
            'effort' => config('assistant.drafts.effort') ?: null,
        ];
    }

    public static function enabled(): bool
    {
        return BusinessSettings::bool(self::ENABLED);
    }

    /** The staff assistant switch; the main switch must be on too. */
    public static function staffEnabled(): bool
    {
        return self::enabled() && self::staffSwitch();
    }

    /** The staff switch alone (shown on the settings page). */
    public static function staffSwitch(): bool
    {
        return BusinessSettings::bool(self::STAFF_ENABLED);
    }

    public static function sharePrices(): bool
    {
        return BusinessSettings::bool(self::SHARE_PRICES);
    }

    /** all | mention */
    public static function groupTrigger(): string
    {
        $trigger = BusinessSettings::string(self::GROUP_TRIGGER);

        return in_array($trigger, self::GROUP_TRIGGERS, true) ? $trigger : 'all';
    }

    public static function requireKnownPhone(): bool
    {
        return BusinessSettings::bool(self::REQUIRE_KNOWN_PHONE);
    }

    public static function pauseAfterStaffMinutes(): int
    {
        return max(0, BusinessSettings::int(self::PAUSE_AFTER_STAFF_MINUTES));
    }

    /** Customer replies per day (groups and private chats). */
    public static function dailyRunsLimit(): int
    {
        return max(0, BusinessSettings::int(self::DAILY_RUNS_LIMIT));
    }

    /** Staff replies per day over all staff users. */
    public static function staffDailyRunsLimit(): int
    {
        return max(0, BusinessSettings::int(self::STAFF_DAILY_RUNS_LIMIT));
    }

    public static function staffRatePerHour(): int
    {
        return max(1, BusinessSettings::int(self::STAFF_RATE_PER_HOUR));
    }

    public static function staffRatePerDay(): int
    {
        return max(1, BusinessSettings::int(self::STAFF_RATE_PER_DAY));
    }

    /** Days staff conversations are kept (assistant:prune-staff); config only. */
    public static function staffRetentionDays(): int
    {
        return max(1, (int) config('assistant.staff.retention_days', 30));
    }

    public static function apiKeySet(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public static function model(): string
    {
        return (string) config('services.anthropic.model');
    }
}
