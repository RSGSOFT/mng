<?php

namespace Tests\Feature\Hikvision;

use App\Livewire\Settings\AttendanceDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\Hikvision\HikvisionSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesHikvision;
use Tests\TestCase;

/**
 * Settings > Attendance terminal: administrators only; the address, the device login and its
 * password, with a connection test that shows what the device says about itself.
 */
class AttendanceDeviceScreenTest extends TestCase
{
    use FakesHikvision, RefreshDatabase;

    private function page(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? User::factory()->admin()->create())->test(AttendanceDevice::class);
    }

    private function settings(): HikvisionSettings
    {
        return app(HikvisionSettings::class);
    }

    public function test_an_administrator_opens_the_page_from_the_settings_menu(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.attendance-device'))
            ->assertOk()
            ->assertSee(__('hikvision.sections.connection'))
            ->assertSee(__('hikvision.read_only_note'))
            ->assertSee(__('hikvision.status.not_configured'))
            ->assertSee('href="'.route('settings.attendance-device').'"', false)
            ->assertSee(__('nav.settings_attendance_device'));

        $this->assertSame('/settings/attendance-device', route('settings.attendance-device', [], false));
        Http::assertNothingSent();
    }

    public function test_nobody_but_an_administrator_opens_the_page(): void
    {
        foreach ([User::factory()->manager()->create(), User::factory()->warehouseOperator()->create()] as $user) {
            $this->actingAs($user)->get(route('settings.attendance-device'))->assertForbidden();
            Livewire::actingAs($user)->test(AttendanceDevice::class)->assertForbidden();
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(__('nav.settings_attendance_device'));
        }

        auth()->logout();
        $this->get(route('settings.attendance-device'))->assertRedirect();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return ['check' => ['check'], 'save' => ['save']];
    }

    #[DataProvider('actions')]
    public function test_every_action_is_refused_to_a_person_who_is_not_an_administrator(string $action): void
    {
        $this->fakeDevice();
        $page = $this->page()->set('address', '192.168.50.9')->set('login', 'admin')->set('password', 'typed');
        $before = Setting::query()->pluck('value', 'key')->all();

        $this->actingAs(User::factory()->manager()->create());
        $page->call($action)->assertForbidden();

        $this->assertSame($before, Setting::query()->pluck('value', 'key')->all());
        Http::assertNothingSent();
    }

    public function test_check_tests_the_typed_values_and_shows_the_device(): void
    {
        $this->travelTo('2026-11-25 16:00:00');
        $this->fakeDevice('2026-11-25T16:00:05+00:00');

        $this->page()
            ->set('address', '192.168.50.9')
            ->set('login', 'admin')
            ->set('password', 'typed-secret')
            ->call('check')
            ->assertHasNoErrors()
            ->assertSet('checkState', 'ok')
            ->assertSet('address', 'https://192.168.50.9')
            ->assertSee(__('hikvision.check.ok'))
            ->assertSee('DS-K1T343EWX')
            ->assertSee('V4.48.0 build 260212')
            ->assertSee('25.11.2026 16:00:05')
            ->assertDontSee(__('hikvision.warnings.clock_is_off'))
            ->assertDontSee(__('hikvision.warnings.clock_is_manual'))
            ->assertDontSee('typed-secret');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://192.168.50.9/ISAPI/System/deviceInfo');
        $this->assertFalse($this->settings()->isConfigured(), 'A check saves nothing.');
    }

    public function test_check_with_an_empty_password_field_uses_the_saved_password(): void
    {
        $this->configureDevice();
        $this->fakeDevice();

        $this->page()->assertSet('password', '')->call('check')->assertHasNoErrors()->assertSet('checkState', 'ok');
    }

    public function test_check_warns_about_the_clock(): void
    {
        $this->travelTo('2026-11-25 16:00:00');
        $this->configureDevice();
        $this->fakeDevice('2026-11-25T15:40:00+00:00', 'manual');

        $this->page()->call('check')
            ->assertSet('checkState', 'ok')
            ->assertSee(__('hikvision.warnings.clock_is_off'))
            ->assertSee(__('hikvision.warnings.clock_is_manual'))
            ->assertDontSee(__('hikvision.warnings.not_terminal', ['model' => 'DS-K1T343EWX']));
    }

    public function test_check_warns_when_the_address_belongs_to_another_hikvision_device(): void
    {
        $this->configureDevice();
        $this->fakeDevice(deviceType: 'IPCamera', model: 'DS-2CD2143G2');

        $this->page()->call('check')
            ->assertSet('checkState', 'ok')
            ->assertSee(__('hikvision.warnings.not_terminal', ['model' => 'DS-2CD2143G2']));
    }

    public function test_a_failed_check_shows_what_to_do(): void
    {
        $this->configureDevice();
        $this->fakeDeviceAnswer('', 401);

        $this->page()->call('check')
            ->assertSet('checkState', 'failed')
            ->assertSet('device', null)
            ->assertSee(__('hikvision.errors.unauthorized'));

        $this->fakeDeviceConnectionFailure();

        $this->page()->call('check')
            ->assertSet('checkState', 'failed')
            ->assertSee(__('hikvision.errors.unreachable', ['address' => $this->deviceAddress]));
    }

    public function test_check_needs_an_address_a_login_and_some_password(): void
    {
        Http::fake();

        $this->page()->call('check')->assertHasErrors(['address' => 'required', 'login' => 'required', 'password' => 'required']);
        $this->page()->set('address', '192.168.50.9/doc/index.html')->set('login', 'ad:min')->set('password', 'x')->call('check')
            ->assertHasErrors(['address' => 'regex', 'login' => 'not_regex']);
        $this->page()->set('address', 'https://admin:x@192.168.50.9')->set('login', 'admin')->set('password', 'x')->call('check')
            ->assertHasErrors(['address' => 'regex']);

        Http::assertNothingSent();
    }

    public function test_saving_stores_the_connection_encrypted_and_never_shows_the_password(): void
    {
        Http::fake();
        $admin = User::factory()->admin()->create();

        $this->page($admin)
            ->set('address', '192.168.50.9')
            ->set('login', ' admin ')
            ->set('password', 'typed-secret')
            ->set('acceptOwnCertificate', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('password', '')
            ->assertSet('address', 'https://192.168.50.9')
            ->assertSet('login', 'admin')
            ->assertSee(__('hikvision.flash.saved'))
            ->assertSee(__('hikvision.status.configured'))
            ->assertDontSee('typed-secret');

        $stored = Setting::query()->where('key', HikvisionSettings::PASSWORD)->firstOrFail();
        $this->assertNotSame('typed-secret', $stored->value);
        $this->assertSame('typed-secret', Crypt::decryptString($stored->value));
        $this->assertSame($admin->id, $stored->updated_by);
        $this->assertSame('https://192.168.50.9', $this->settings()->address());
        $this->assertSame('admin', $this->settings()->login());
        $this->assertFalse($this->settings()->acceptsOwnCertificate());
        $this->assertTrue($this->settings()->isConfigured());
        Http::assertNothingSent();
    }

    public function test_saving_with_an_empty_password_field_keeps_the_saved_password(): void
    {
        $this->configureDevice();
        $before = Setting::get(HikvisionSettings::PASSWORD);

        $this->page()->set('address', '192.168.50.77')->call('save')->assertHasNoErrors();

        $this->assertSame($before, Setting::get(HikvisionSettings::PASSWORD));
        $this->assertSame('https://192.168.50.77', $this->settings()->address());
        $this->assertTrue($this->settings()->isConfigured());
    }

    public function test_the_saved_password_never_reaches_the_browser(): void
    {
        $this->configureDevice();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.attendance-device'))
            ->assertOk()
            ->assertSee(__('hikvision.password.saved'))
            ->assertDontSee($this->devicePassword)
            ->assertDontSee((string) Setting::get(HikvisionSettings::PASSWORD));
    }

    public function test_the_device_own_certificate_is_accepted_until_switched_off(): void
    {
        $this->assertTrue($this->settings()->acceptsOwnCertificate());
        $this->page()->assertSet('acceptOwnCertificate', true);
    }

    public function test_a_password_that_cannot_be_decrypted_counts_as_missing(): void
    {
        $this->configureDevice();
        Setting::putMany([HikvisionSettings::PASSWORD => 'not-an-encrypted-value']);

        $this->assertFalse($this->settings()->hasPassword());
        $this->assertFalse($this->settings()->isConfigured());
    }
}
