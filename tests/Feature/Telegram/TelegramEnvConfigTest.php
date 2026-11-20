<?php

namespace Tests\Feature\Telegram;

use App\Livewire\Settings\Telegram;
use App\Models\Setting;
use App\Models\User;
use App\Services\Telegram\TelegramAdminAlerts;
use App\Services\Telegram\TelegramClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The bot token, username and administrator alert id may come from .env (TELEGRAM_*) on a fresh
 * install; a value saved in Settings > Telegram bot always wins.
 */
class TelegramEnvConfigTest extends TestCase
{
    use RefreshDatabase;

    private const ENV_TOKEN = '123456:ENV-token-aaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function fromEnv(array $values = []): void
    {
        config(['services.telegram' => [...['bot_token' => self::ENV_TOKEN, 'bot_username' => '@rsg_test_bot', 'admin_chat_id' => '987654321', 'enabled' => null], ...$values]]);
    }

    public function test_the_bot_runs_from_env_values_when_nothing_is_saved(): void
    {
        $this->fromEnv();
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $client = app(TelegramClient::class);

        $this->assertTrue($client->enabled(), 'An .env token switches the bot on by default.');
        $this->assertTrue($client->tokenFromEnv());
        $this->assertSame('rsg_test_bot', $client->botUsername());
        $this->assertSame(987654321, TelegramAdminAlerts::adminChatId());

        $secret = $client->webhookSecret();
        $this->assertSame(48, strlen((string) $secret), 'A webhook secret is created on first use.');
        $this->assertSame($secret, app(TelegramClient::class)->webhookSecret(), 'and then kept.');

        $client->sendMessage(987654321, 'ping');
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/bot'.self::ENV_TOKEN.'/'));
    }

    public function test_telegram_enabled_false_switches_an_env_bot_off(): void
    {
        $this->fromEnv(['enabled' => 'false']);

        $this->assertFalse(app(TelegramClient::class)->enabled());
    }

    public function test_values_saved_on_the_settings_page_win_over_env(): void
    {
        $this->fromEnv();
        Setting::putMany([
            'telegram.bot_token' => Crypt::encryptString('777:SAVED-token-bbbbbbbbbbbbbbbbbbbbbbbbbbbbb'),
            'telegram.enabled' => '0',
            'telegram.bot_username' => 'saved_bot',
            TelegramAdminAlerts::SETTING_KEY => '11112222',
        ]);
        $client = app(TelegramClient::class);

        $this->assertFalse($client->enabled(), 'The saved switch wins.');
        $this->assertFalse($client->tokenFromEnv());
        $this->assertSame('saved_bot', $client->botUsername());
        $this->assertSame(11112222, TelegramAdminAlerts::adminChatId());
    }

    public function test_without_any_token_the_bot_stays_off(): void
    {
        $this->fromEnv(['bot_token' => null]);
        $client = app(TelegramClient::class);

        $this->assertFalse($client->enabled());
        $this->assertNull($client->webhookSecret(), 'No secret is created without a token.');
    }

    public function test_the_settings_page_shows_the_env_values_in_effect(): void
    {
        $this->fromEnv();

        Livewire::actingAs(User::factory()->admin()->create())->test(Telegram::class)
            ->assertSet('enabled', true)
            ->assertSee('@rsg_test_bot')
            ->assertSee('987654321')
            ->assertSee(__('telegram.settings.source_env'))
            ->assertDontSee(self::ENV_TOKEN);
    }
}
