<?php

namespace Tests\Feature\Dalion;

use App\Models\Setting;
use App\Models\User;
use App\Services\Dalion\DalionSettings;
use App\Services\Dalion\ODataClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\Fakes1C;
use Tests\TestCase;

/**
 * Where the 1C connection is kept: .env gives the first address, a saved setting wins, the service
 * password is stored encrypted, and the references are a GUID plus the name at the time.
 */
class DalionSettingsTest extends TestCase
{
    use Fakes1C, RefreshDatabase;

    private function settings(): DalionSettings
    {
        return app(DalionSettings::class);
    }

    public function test_nothing_is_configured_on_a_fresh_install_without_env_values(): void
    {
        $this->assertNull($this->settings()->url());
        $this->assertNull($this->settings()->login());
        $this->assertFalse($this->settings()->hasPassword());
        $this->assertNull($this->settings()->connection());
        $this->assertFalse($this->settings()->isConfigured());
        $this->assertFalse($this->settings()->isComplete());
    }

    public function test_the_env_default_is_used_until_a_setting_is_saved(): void
    {
        config(['dalion.odata_url' => 'http://env.test/base/odata/standard.odata/', 'dalion.service_login' => 'EnvUser', 'dalion.service_password' => 'env-pass']);

        $this->assertSame('http://env.test/base/odata/standard.odata', $this->settings()->url(), 'The trailing slash is dropped.');
        $this->assertTrue($this->settings()->urlFromEnv());
        $this->assertSame('EnvUser', $this->settings()->login());
        $this->assertTrue($this->settings()->isConfigured());

        $this->configure1C();

        $this->assertSame($this->oneCUrl, $this->settings()->url(), 'The saved address wins over .env.');
        $this->assertFalse($this->settings()->urlFromEnv());
        $this->assertSame($this->oneCLogin, $this->settings()->login());

        $this->fake1C();
        app(ODataClient::class)->get('Catalog_Склады');
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), $this->oneCUrl.'/')
            && $request->header('Authorization')[0] === 'Basic '.base64_encode($this->oneCLogin.':'.$this->oneCPassword));
    }

    public function test_the_client_uses_the_env_connection_when_nothing_is_saved(): void
    {
        config(['dalion.odata_url' => 'http://env.test/base/odata/standard.odata', 'dalion.service_login' => 'EnvUser', 'dalion.service_password' => 'env-pass']);
        $this->fake1CWith(fn () => Http::response(['value' => []]));

        app(ODataClient::class)->get('Catalog_Склады');

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'http://env.test/base/odata/standard.odata/Catalog_')
            && $request->header('Authorization')[0] === 'Basic '.base64_encode('EnvUser:env-pass'));
    }

    public function test_the_password_is_stored_encrypted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->settings()->saveConnection($this->oneCUrl.'/', ' '.$this->oneCLogin.' ', $this->oneCPassword, $admin);

        $stored = Setting::query()->where('key', DalionSettings::PASSWORD)->sole();
        $this->assertStringNotContainsString($this->oneCPassword, (string) $stored->value);
        $this->assertSame($this->oneCPassword, Crypt::decryptString((string) $stored->value));
        $this->assertSame($admin->id, $stored->updated_by);
        $this->assertSame($this->oneCUrl, Setting::get(DalionSettings::URL));
        $this->assertSame($this->oneCLogin, Setting::get(DalionSettings::LOGIN));
        $this->assertFalse(Setting::query()->where('value', 'like', '%'.$this->oneCPassword.'%')->exists(), 'The plain password is in no setting.');
    }

    public function test_an_empty_password_keeps_the_saved_one(): void
    {
        $this->configure1C();
        $before = Setting::get(DalionSettings::PASSWORD);

        $this->settings()->saveConnection('http://other.test/odata/standard.odata', 'Other', '');
        $this->settings()->saveConnection('http://other.test/odata/standard.odata', 'Other', null);

        $this->assertSame($before, Setting::get(DalionSettings::PASSWORD));
        $this->assertTrue($this->settings()->isConfigured());
        $this->assertSame('http://other.test/odata/standard.odata', $this->settings()->connection()?->url);
        $this->assertSame('Basic '.base64_encode('Other:'.$this->oneCPassword), $this->settings()->connection()?->authorizationHeader());
    }

    public function test_configured_needs_address_login_and_password(): void
    {
        Setting::putMany([DalionSettings::URL => $this->oneCUrl, DalionSettings::LOGIN => $this->oneCLogin]);
        $this->assertFalse($this->settings()->isConfigured(), 'No password yet.');

        $this->configure1C();
        $this->assertTrue($this->settings()->isConfigured());

        Setting::putMany([DalionSettings::LOGIN => '']);
        $this->assertFalse($this->settings()->isConfigured(), 'No login.');
    }

    public function test_a_password_that_cannot_be_decrypted_counts_as_missing(): void
    {
        Setting::putMany([DalionSettings::URL => $this->oneCUrl, DalionSettings::LOGIN => $this->oneCLogin, DalionSettings::PASSWORD => 'not-a-ciphertext']);

        $this->assertFalse($this->settings()->hasPassword());
        $this->assertFalse($this->settings()->isConfigured());
    }

    public function test_complete_needs_the_four_required_references_but_not_the_purchase_price(): void
    {
        $this->configure1C();
        $this->assertFalse($this->settings()->isComplete());

        $this->settings()->saveReferences([
            'price_category_sell' => ['id' => strtoupper($this->retailCategory), 'name' => 'Розничная'],
            'warehouse_main' => ['id' => $this->showroom, 'name' => 'Торговый зал'],
            'firm' => ['id' => $this->mainFirm, 'name' => 'Основная фирма'],
        ]);
        $this->assertFalse($this->settings()->isComplete(), 'The currency is still missing.');

        $this->settings()->saveReferences(['currency' => ['id' => $this->sum, 'name' => 'SUM']]);
        $this->assertTrue($this->settings()->isComplete());
        $this->assertSame(['id' => $this->retailCategory, 'name' => 'Розничная'], $this->settings()->reference('price_category_sell'), 'GUID lowercase, with the name at the time.');
        $this->assertNull($this->settings()->reference('price_category_purchase'));

        $this->settings()->saveReferences(['firm' => null]);
        $this->assertNull($this->settings()->reference('firm'));
        $this->assertFalse($this->settings()->isComplete());
    }

    public function test_references_alone_do_not_make_the_settings_complete(): void
    {
        $this->complete1C();
        $this->assertTrue($this->settings()->isComplete());

        Setting::forget([DalionSettings::PASSWORD]);

        $this->assertFalse($this->settings()->isComplete(), 'Not configured means not complete.');
    }
}
