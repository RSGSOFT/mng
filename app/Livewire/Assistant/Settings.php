<?php

namespace App\Livewire\Assistant;

use App\Models\Setting;
use App\Services\Assistant\AssistantSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * AI assistant > Settings (Spec 03 section 25.6, admins only: `manage` on Setting). The switches
 * that used to live only in .env are stored in the `settings` table under the config key and win
 * over the .env value (read through AssistantSettings). The API key and the model stay in .env:
 * the page shows only whether the key is set and the model name, never the key. Every save is
 * attributed (`settings.updated_by`) and the changed values are written to the activity log.
 */
#[Layout('layouts.app')]
class Settings extends Component
{
    public bool $enabled = true;

    public bool $staffEnabled = true;

    public bool $sharePrices = false;

    public string $groupTrigger = 'all';

    public bool $requireKnownPhone = true;

    public string $pauseAfterStaffMinutes = '30';

    public string $dailyRunsLimit = '1500';

    public string $staffDailyRunsLimit = '300';

    public string $staffRatePerHour = '30';

    public string $staffRatePerDay = '120';

    public string $draftsDailyLimit = '30';

    public string $draftsPerUserPerHour = '10';

    public function mount(): void
    {
        $this->authorize('manage', Setting::class);
        $this->fill($this->current());
    }

    public function save(): void
    {
        $this->authorize('manage', Setting::class);
        $this->validate([
            'groupTrigger' => ['required', Rule::in(AssistantSettings::GROUP_TRIGGERS)],
            'pauseAfterStaffMinutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'dailyRunsLimit' => ['required', 'integer', 'min:0', 'max:100000'],
            'staffDailyRunsLimit' => ['required', 'integer', 'min:0', 'max:100000'],
            'staffRatePerHour' => ['required', 'integer', 'min:1', 'max:1000'],
            'staffRatePerDay' => ['required', 'integer', 'min:1', 'max:10000'],
            'draftsDailyLimit' => ['required', 'integer', 'min:0', 'max:1000'],
            'draftsPerUserPerHour' => ['required', 'integer', 'min:1', 'max:100'],
        ], [], [
            'groupTrigger' => __('kb.settings.group_trigger'),
            'pauseAfterStaffMinutes' => __('kb.settings.pause_after_staff_minutes'),
            'dailyRunsLimit' => __('kb.settings.daily_runs_limit'),
            'staffDailyRunsLimit' => __('kb.settings.staff_daily_runs_limit'),
            'staffRatePerHour' => __('kb.settings.staff_rate_per_hour'),
            'staffRatePerDay' => __('kb.settings.staff_rate_per_day'),
            'draftsDailyLimit' => __('kb.settings.drafts_daily_limit'),
            'draftsPerUserPerHour' => __('kb.settings.drafts_per_user_per_hour'),
        ]);

        $before = $this->stored($this->current());
        $after = $this->stored([
            'enabled' => $this->enabled, 'staffEnabled' => $this->staffEnabled, 'sharePrices' => $this->sharePrices,
            'groupTrigger' => $this->groupTrigger, 'requireKnownPhone' => $this->requireKnownPhone,
            'pauseAfterStaffMinutes' => $this->pauseAfterStaffMinutes, 'dailyRunsLimit' => $this->dailyRunsLimit,
            'staffDailyRunsLimit' => $this->staffDailyRunsLimit, 'staffRatePerHour' => $this->staffRatePerHour, 'staffRatePerDay' => $this->staffRatePerDay,
            'draftsDailyLimit' => $this->draftsDailyLimit, 'draftsPerUserPerHour' => $this->draftsPerUserPerHour,
        ]);
        $changes = [];

        foreach ($after as $key => $value) {
            if ($before[$key] !== $value) {
                $changes[$key] = ['from' => $before[$key], 'to' => $value];
            }
        }

        if ($changes !== []) {
            Setting::putMany($after, auth()->user());
            auth()->user()->logActivity('assistant_settings_changed', ['changes' => $changes]);
        }

        $this->fill($this->current());
        session()->flash('status', __('kb.settings.saved'));
    }

    /**
     * The values in force now (stored setting, else .env / config).
     *
     * @return array<string, bool|string>
     */
    protected function current(): array
    {
        return [
            'enabled' => AssistantSettings::enabled(),
            'staffEnabled' => AssistantSettings::staffSwitch(),
            'sharePrices' => AssistantSettings::sharePrices(),
            'groupTrigger' => AssistantSettings::groupTrigger(),
            'requireKnownPhone' => AssistantSettings::requireKnownPhone(),
            'pauseAfterStaffMinutes' => (string) AssistantSettings::pauseAfterStaffMinutes(),
            'dailyRunsLimit' => (string) AssistantSettings::dailyRunsLimit(),
            'staffDailyRunsLimit' => (string) AssistantSettings::staffDailyRunsLimit(),
            'staffRatePerHour' => (string) AssistantSettings::staffRatePerHour(),
            'staffRatePerDay' => (string) AssistantSettings::staffRatePerDay(),
            'draftsDailyLimit' => (string) AssistantSettings::draftsDailyLimit(),
            'draftsPerUserPerHour' => (string) AssistantSettings::draftsPerUserPerHour(),
        ];
    }

    /**
     * Page values as `settings` rows (config key => string).
     *
     * @param  array<string, bool|string>  $values
     * @return array<string, string>
     */
    protected function stored(array $values): array
    {
        $flag = fn (bool|string $value): string => $value === true || $value === '1' ? '1' : '0';

        return [
            AssistantSettings::ENABLED => $flag($values['enabled']),
            AssistantSettings::STAFF_ENABLED => $flag($values['staffEnabled']),
            AssistantSettings::SHARE_PRICES => $flag($values['sharePrices']),
            AssistantSettings::GROUP_TRIGGER => (string) $values['groupTrigger'],
            AssistantSettings::REQUIRE_KNOWN_PHONE => $flag($values['requireKnownPhone']),
            AssistantSettings::PAUSE_AFTER_STAFF_MINUTES => (string) (int) $values['pauseAfterStaffMinutes'],
            AssistantSettings::DAILY_RUNS_LIMIT => (string) (int) $values['dailyRunsLimit'],
            AssistantSettings::STAFF_DAILY_RUNS_LIMIT => (string) (int) $values['staffDailyRunsLimit'],
            AssistantSettings::STAFF_RATE_PER_HOUR => (string) (int) $values['staffRatePerHour'],
            AssistantSettings::STAFF_RATE_PER_DAY => (string) (int) $values['staffRatePerDay'],
            AssistantSettings::DRAFTS_DAILY_LIMIT => (string) (int) $values['draftsDailyLimit'],
            AssistantSettings::DRAFTS_PER_USER_PER_HOUR => (string) (int) $values['draftsPerUserPerHour'],
        ];
    }

    public function render(): View
    {
        return view('livewire.assistant.settings', [
            'apiKeySet' => AssistantSettings::apiKeySet(),
            'model' => AssistantSettings::model(),
        ])->title(__('kb.settings.title'));
    }
}
