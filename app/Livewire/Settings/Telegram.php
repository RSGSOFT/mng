<?php

namespace App\Livewire\Settings;

use App\Models\Setting;
use App\Services\Telegram\Exceptions\TelegramException;
use App\Services\Telegram\TelegramAdminAlerts;
use App\Services\Telegram\TelegramChats;
use App\Services\Telegram\TelegramClient;
use App\Support\BusinessSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings > Telegram bot (admins). Connection: the token, bot name and admin alert id come from
 * the server .env (TELEGRAM_*), are shown with their source and can be checked ("Check connection",
 * "Set webhook", "Send test alert"); a value saved here by an older setup can be removed so .env
 * applies. Behaviour: on/off switch, service updates in customer groups, log retention.
 * Network calls to Telegram happen only on the admin's explicit button press.
 */
#[Layout('layouts.app')]
class Telegram extends Component
{
    public bool $enabled = false;

    public string $webhookStatus = '';

    /** Spec 09 section 14: service ticket updates in customers' Telegram groups. */
    public bool $serviceGroupUpdates = true;

    /** Days the Telegram logs are kept (telegram:prune). */
    public string $retentionDays = '365';

    public function mount(): void
    {
        $this->authorize('manage', Setting::class);
        $this->enabled = app(TelegramClient::class)->enabled();
        $this->serviceGroupUpdates = BusinessSettings::bool('service.telegram_group_updates');
        $this->retentionDays = (string) BusinessSettings::int('operations.retention.telegram_days');
    }

    /**
     * Bot behaviour stored in the CRM. The token, bot name and admin alert id are set in .env.
     */
    public function save(): void
    {
        $this->authorize('manage', Setting::class);
        $this->validate(['retentionDays' => ['required', 'integer', 'min:30', 'max:3650']], [], ['retentionDays' => __('telegram.settings.retention_days')]);

        $values = ['telegram.enabled' => $this->enabled ? '1' : '0', 'service.telegram_group_updates' => $this->serviceGroupUpdates ? '1' : '0', 'operations.retention.telegram_days' => (string) (int) $this->retentionDays];

        if (Setting::get('telegram.webhook_secret') === null) {
            $values['telegram.webhook_secret'] = Str::random(48);
        }

        Setting::putMany($values, auth()->user());
        session()->flash('status', __('telegram.settings.saved'));
    }

    /** A token saved on this page by an older setup wins over .env: remove it so TELEGRAM_BOT_TOKEN is used. */
    public function forgetSavedToken(): void
    {
        $this->authorize('manage', Setting::class);
        $this->forget('telegram.bot_token');
        Cache::forget('telegram.can_read_all_group_messages');
        session()->flash('status', __('telegram.settings.saved_value_removed'));
    }

    /** Same for an admin alert id saved on this page: TELEGRAM_ADMIN_CHAT_ID is used afterwards. */
    public function forgetSavedAdminId(): void
    {
        $this->authorize('manage', Setting::class);
        $this->forget(TelegramAdminAlerts::SETTING_KEY);
        session()->flash('status', __('telegram.settings.saved_value_removed'));
    }

    public function regenerateSecret(): void
    {
        $this->authorize('manage', Setting::class);
        Setting::putMany(['telegram.webhook_secret' => Str::random(48)], auth()->user());
        session()->flash('status', __('telegram.settings.secret_regenerated'));
    }

    public function test(TelegramClient $client): void
    {
        $this->authorize('manage', Setting::class);

        try {
            $me = $client->getMe();
            Setting::putMany([
                'telegram.bot_username' => (string) ($me['username'] ?? ''),
                'telegram.bot_id' => (string) ($me['id'] ?? ''),
                'telegram.bot_name' => (string) ($me['first_name'] ?? ''),
            ], auth()->user());
            app(TelegramChats::class)->observeContact($me);
            $this->username = (string) ($me['username'] ?? '');
            Cache::forget('telegram.can_read_all_group_messages');
            $readsGroups = $client->canReadAllGroupMessages();
            session()->flash('status', __('telegram.settings.test_ok', ['username' => $this->username]).' '.match ($readsGroups) {
                true => __('telegram.settings.groups_read_yes'),
                false => __('telegram.settings.groups_read_no'),
                null => '',
            });
        } catch (TelegramException $exception) {
            session()->flash('error', __('telegram.settings.failed', ['reason' => $exception->reason]));
        }
    }

    public function testAdmin(TelegramAdminAlerts $alerts): void
    {
        $this->authorize('manage', Setting::class);

        if (TelegramAdminAlerts::adminChatId() === null) {
            session()->flash('error', __('telegram.settings.admin_not_saved'));

            return;
        }

        $alerts->sendTest()
            ? session()->flash('status', __('telegram.settings.test_admin_ok'))
            : session()->flash('error', __('telegram.settings.test_admin_failed'));
    }

    public function setWebhook(TelegramClient $client): void
    {
        $this->authorize('manage', Setting::class);

        try {
            $client->setWebhook(route('telegram.webhook'), (string) $client->webhookSecret());
            $info = $client->getWebhookInfo();
            $this->webhookStatus = __('telegram.settings.webhook_status', ['url' => (string) ($info['url'] ?? ''), 'pending' => (int) ($info['pending_update_count'] ?? 0)]);
            session()->flash('status', __('telegram.settings.webhook_set'));
        } catch (TelegramException $exception) {
            session()->flash('error', __('telegram.settings.failed', ['reason' => $exception->reason]));
        }
    }

    public function render(): View
    {
        $client = app(TelegramClient::class);
        $tokenSource = filled(Setting::get('telegram.bot_token')) ? 'saved' : ($client->tokenFromEnv() ? 'env' : null);

        return view('livewire.settings.telegram', [
            'tokenSource' => $tokenSource,
            'username' => $client->botUsername(),
            'botName' => Setting::get('telegram.bot_name'),
            'adminChatId' => TelegramAdminAlerts::adminChatId(),
            'adminSource' => Setting::get(TelegramAdminAlerts::SETTING_KEY) !== null ? 'saved' : 'env',
            'secretSet' => filled(Setting::get('telegram.webhook_secret')),
        ])->title(__('nav.settings_telegram'));
    }

    private function forget(string $key): void
    {
        Setting::query()->where('key', $key)->get()->each->delete();
    }
}
