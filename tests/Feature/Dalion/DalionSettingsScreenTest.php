<?php

namespace Tests\Feature\Dalion;

use App\Livewire\Settings\Dalion;
use App\Models\Setting;
use App\Models\User;
use App\Services\Dalion\DalionSettings;
use App\Services\Dalion\ObjectNames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\Fakes1C;
use Tests\TestCase;

/**
 * Settings > 1C connection: administrators only; the connection card with its check, and the
 * company-wide choices taken from live 1C lists.
 */
class DalionSettingsScreenTest extends TestCase
{
    use Fakes1C, RefreshDatabase;

    private function page(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? User::factory()->admin()->create())->test(Dalion::class);
    }

    /** @return array<string, string> */
    private function validChoices(): array
    {
        return [
            'price_category_sell' => $this->retailCategory,
            'price_category_purchase' => $this->purchaseCategory,
            'warehouse_main' => $this->showroom,
            'firm' => $this->mainFirm,
            'currency' => $this->sum,
        ];
    }

    public function test_an_administrator_opens_the_page_from_the_settings_menu(): void
    {
        $this->fake1C();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.dalion'))
            ->assertOk()
            ->assertSee(__('dalion.sections.connection'))
            ->assertSee(__('dalion.read_only_note'))
            ->assertSee(__('dalion.status.not_configured'))
            ->assertSee('href="'.route('settings.dalion').'"', false)
            ->assertSee(__('nav.settings_dalion'));

        $this->assertSame('/settings/1c', route('settings.dalion', [], false));
        Http::assertNothingSent();
    }

    public function test_nobody_but_an_administrator_opens_the_page(): void
    {
        foreach ([User::factory()->manager()->create(), User::factory()->warehouseOperator()->create()] as $user) {
            $this->actingAs($user)->get(route('settings.dalion'))->assertForbidden();
            Livewire::actingAs($user)->test(Dalion::class)->assertForbidden();
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(__('nav.settings_dalion'));
        }

        auth()->logout();
        $this->get(route('settings.dalion'))->assertRedirect();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return ['check' => ['check'], 'save connection' => ['saveConnection'], 'load lists' => ['loadLists'], 'save choices' => ['saveChoices']];
    }

    #[DataProvider('actions')]
    public function test_every_action_is_refused_to_a_person_who_is_not_an_administrator(string $action): void
    {
        $this->configure1C();
        $this->fake1C();
        $page = $this->page()->set('password', 'typed')->set('choices', $this->validChoices());
        $before = Setting::query()->pluck('value', 'key')->all();

        $this->actingAs(User::factory()->manager()->create());
        $page->call($action)->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame($before, Setting::query()->pluck('value', 'key')->all());
    }

    public function test_the_status_line_follows_the_settings(): void
    {
        $this->page()->assertSee(__('dalion.status.not_configured'))->assertSee(__('dalion.help.company_locked'));

        $this->configure1C();
        $this->page()->assertSee(__('dalion.status.incomplete'))->assertDontSee(__('dalion.help.company_locked'));

        $this->complete1C();
        $this->page()->assertSee(__('dalion.status.ready'))->assertDontSee(__('dalion.status.incomplete'));
    }

    public function test_the_first_address_comes_from_env(): void
    {
        config(['dalion.odata_url' => 'http://env.test/base/odata/standard.odata']);

        $this->page()->assertSet('url', 'http://env.test/base/odata/standard.odata')->assertSee(__('dalion.help.url_from_env'));
    }

    public function test_check_tests_the_typed_values_and_shows_the_number_of_published_objects(): void
    {
        $this->fake1C();

        $this->page()
            ->set('url', $this->oneCUrl.'/')
            ->set('login', $this->oneCLogin)
            ->set('password', $this->oneCPassword)
            ->call('check')
            ->assertHasNoErrors()
            ->assertSet('checkState', 'ok')
            ->assertSee(__('dalion.check.ok', ['count' => 11]))
            ->assertSee(__('dalion.check.all_published'))
            ->assertDontSee(__('dalion.check.missing'));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === $this->oneCUrl.'/?$format=json'
            && $request->header('Authorization')[0] === 'Basic '.base64_encode($this->oneCLogin.':'.$this->oneCPassword));
        $this->assertNull(Setting::get(DalionSettings::URL), 'Checking saves nothing.');
    }

    public function test_check_lists_the_missing_objects_by_their_1c_names(): void
    {
        $this->fake1C(array_values(array_diff(ObjectNames::REQUIRED, ['Document_Счет', 'InformationRegister_Штрихкоды'])));

        $this->page()
            ->set('url', $this->oneCUrl)->set('login', $this->oneCLogin)->set('password', $this->oneCPassword)
            ->call('check')
            ->assertSet('checkState', 'ok')
            ->assertSee(__('dalion.check.ok', ['count' => 9]))
            ->assertSee(__('dalion.check.missing'))
            ->assertSee('Документ «Счёт»')
            ->assertSee('Регистр сведений «Штрихкоды»')
            ->assertDontSee('Справочник «Склады»');
    }

    public function test_check_with_an_empty_password_field_uses_the_saved_password(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()->assertSet('password', '')->call('check')->assertSet('checkState', 'ok');

        Http::assertSent(fn (Request $request): bool => $request->header('Authorization')[0] === 'Basic '.base64_encode($this->oneCLogin.':'.$this->oneCPassword));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function checkFailures(): array
    {
        return [
            'wrong password' => ['fake1CWrongPassword', 'unauthorized'],
            'no rights' => ['fake1CNoRights', 'forbidden'],
            'not OData' => ['fake1CNotOData', 'not_odata'],
            'unreachable' => ['fake1CUnreachable', 'unreachable'],
        ];
    }

    #[DataProvider('checkFailures')]
    public function test_a_failed_check_shows_what_1c_answered(string $fake, string $key): void
    {
        $this->{$fake}();

        $this->page()
            ->set('url', $this->oneCUrl)->set('login', $this->oneCLogin)->set('password', $this->oneCPassword)
            ->call('check')
            ->assertSet('checkState', 'failed')
            ->assertSee(__('dalion.errors.'.$key, ['url' => $this->oneCUrl, 'object' => ObjectNames::for('')]))
            ->assertDontSee(__('dalion.check.all_published'));
    }

    public function test_check_needs_an_address_a_login_and_some_password(): void
    {
        $this->fake1C();

        $this->page()
            ->set('url', 'ftp://1c.test/odata')->set('login', '')->set('password', '')
            ->call('check')
            ->assertHasErrors(['url', 'login', 'password'])
            ->assertSet('checkState', null);

        Http::assertNothingSent();
    }

    public function test_saving_stores_the_connection_without_a_check_and_never_shows_the_password(): void
    {
        $admin = User::factory()->admin()->create();

        $page = $this->page($admin)
            ->set('url', $this->oneCUrl.'/')->set('login', $this->oneCLogin)->set('password', $this->oneCPassword)
            ->call('saveConnection')
            ->assertHasNoErrors()
            ->assertSet('password', '')
            ->assertSet('url', $this->oneCUrl)
            ->assertSee(__('dalion.password.saved'))
            ->assertDontSee($this->oneCPassword);

        $this->assertStringNotContainsString($this->oneCPassword, json_encode($page->snapshot, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString(base64_encode($this->oneCLogin.':'.$this->oneCPassword), json_encode($page->snapshot));
        $this->assertSame($this->oneCPassword, Crypt::decryptString((string) Setting::get(DalionSettings::PASSWORD)));
        $this->assertTrue(app(DalionSettings::class)->isConfigured());

        $reopened = $this->page($admin)->assertSet('password', '')->assertSet('login', $this->oneCLogin)->assertDontSee($this->oneCPassword);
        $this->assertStringNotContainsString($this->oneCPassword, json_encode($reopened->snapshot, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString((string) Setting::get(DalionSettings::PASSWORD), $reopened->html().json_encode($reopened->snapshot), 'Not even the ciphertext is sent.');

        $this->actingAs($admin)->get(route('settings.dalion'))->assertOk()->assertDontSee($this->oneCPassword);
    }

    public function test_saving_with_an_empty_password_field_keeps_the_saved_password(): void
    {
        $this->configure1C();

        $this->page()->set('url', 'http://new.test/odata/standard.odata')->set('login', 'Новый')->call('saveConnection')->assertHasNoErrors();

        $this->assertSame('http://new.test/odata/standard.odata', Setting::get(DalionSettings::URL));
        $this->assertSame('Новый', Setting::get(DalionSettings::LOGIN));
        $this->assertSame($this->oneCPassword, Crypt::decryptString((string) Setting::get(DalionSettings::PASSWORD)));
    }

    public function test_the_first_save_needs_a_password_and_a_real_address(): void
    {
        $this->page()->set('url', $this->oneCUrl)->set('login', $this->oneCLogin)->call('saveConnection')->assertHasErrors(['password']);
        $this->page()->set('url', 'not an address')->set('login', 'a:b')->set('password', 'x')->call('saveConnection')->assertHasErrors(['url', 'login']);

        $this->assertNull(Setting::get(DalionSettings::URL));
    }

    public function test_the_lists_are_loaded_from_1c(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()
            ->assertSet('listsLoaded', false)
            ->assertSeeHtml('wire:init="loadLists"')
            ->call('loadLists')
            ->assertSet('listsLoaded', true)
            ->assertSet('listsError', '')
            ->assertSee(['Розничная', 'Закупочная', 'Торговый зал', 'Основная фирма', 'SUM (860)'])
            ->assertSee(__('dalion.help.price_category_purchase'))
            ->assertDontSee(['Архив цен', 'Старый склад', 'EUR']);

        Http::assertSentCount(4);
    }

    public function test_nothing_is_asked_from_1c_before_the_connection_is_saved(): void
    {
        $this->fake1C();

        $this->page()->assertDontSeeHtml('wire:init="loadLists"')->call('loadLists')->assertSet('listsLoaded', false);

        Http::assertNothingSent();
    }

    public function test_the_choices_are_saved_with_their_names(): void
    {
        $this->configure1C();
        $this->fake1C();
        $admin = User::factory()->admin()->create();

        $this->page($admin)
            ->call('loadLists')
            ->set('choices', $this->validChoices())
            ->call('saveChoices')
            ->assertHasNoErrors()
            ->assertSee(__('dalion.status.ready'));

        $settings = app(DalionSettings::class);
        $this->assertSame(['id' => $this->retailCategory, 'name' => 'Розничная'], $settings->reference('price_category_sell'));
        $this->assertSame(['id' => $this->purchaseCategory, 'name' => 'Закупочная'], $settings->reference('price_category_purchase'));
        $this->assertSame(['id' => $this->showroom, 'name' => 'Торговый зал'], $settings->reference('warehouse_main'));
        $this->assertSame(['id' => $this->mainFirm, 'name' => 'Основная фирма'], $settings->reference('firm'));
        $this->assertSame(['id' => $this->sum, 'name' => 'SUM'], $settings->reference('currency'));
        $this->assertTrue($settings->isComplete());
        $this->assertSame($admin->id, Setting::query()->where('key', 'dalion.firm')->value('updated_by'));

        $this->page($admin)->assertSet('choices.firm', $this->mainFirm)->assertSet('choices.currency', $this->sum);
    }

    public function test_the_purchase_price_category_is_optional(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()->call('loadLists')
            ->set('choices', [...$this->validChoices(), 'price_category_purchase' => ''])
            ->call('saveChoices')
            ->assertHasNoErrors();

        $this->assertNull(app(DalionSettings::class)->reference('price_category_purchase'));
        $this->assertTrue(app(DalionSettings::class)->isComplete());
    }

    public function test_sell_and_purchase_price_category_must_differ(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()->call('loadLists')
            ->set('choices', [...$this->validChoices(), 'price_category_purchase' => $this->retailCategory])
            ->call('saveChoices')
            ->assertHasErrors(['choices.price_category_purchase'])
            ->assertSee(__('dalion.errors.same_price_category'));

        $this->assertNull(app(DalionSettings::class)->reference('price_category_sell'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredChoices(): array
    {
        return array_combine(DalionSettings::REQUIRED_REFERENCES, array_map(fn (string $name): array => [$name], DalionSettings::REQUIRED_REFERENCES));
    }

    #[DataProvider('requiredChoices')]
    public function test_each_required_choice_is_enforced(string $field): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()->call('loadLists')
            ->set('choices', [...$this->validChoices(), $field => ''])
            ->call('saveChoices')
            ->assertHasErrors(['choices.'.$field => 'required']);

        $this->assertFalse(app(DalionSettings::class)->isComplete());
    }

    public function test_a_value_that_is_not_in_the_1c_list_is_refused(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()->call('loadLists')
            ->set('choices', [...$this->validChoices(), 'warehouse_main' => 'b1b2c3d4-0000-0000-0000-000000000003'])
            ->call('saveChoices')
            ->assertHasErrors(['choices.warehouse_main']);

        $this->page()->call('loadLists')
            ->set('choices', [...$this->validChoices(), 'firm' => $this->showroom])
            ->call('saveChoices')
            ->assertHasErrors(['choices.firm']);
    }

    public function test_choices_cannot_be_saved_before_the_lists_are_loaded(): void
    {
        $this->configure1C();
        $this->fake1C();

        $this->page()->set('choices', $this->validChoices())->call('saveChoices')
            ->assertHasErrors(['choices'])
            ->assertSee(__('dalion.errors.lists_not_loaded'));

        $this->assertNull(app(DalionSettings::class)->reference('firm'));
    }

    public function test_the_saved_choices_stay_visible_when_1c_is_unreachable(): void
    {
        $this->complete1C();
        $this->fake1CUnreachable();

        $this->page()
            ->call('loadLists')
            ->assertSet('listsLoaded', false)
            ->assertSee(__('dalion.errors.unreachable', ['url' => $this->oneCUrl]))
            ->assertSee(__('dalion.help.saved_shown'))
            ->assertSee(['Розничная', 'Торговый зал', 'Основная фирма', 'SUM'])
            ->assertSee(__('dalion.status.ready'))
            ->assertSet('choices.warehouse_main', $this->showroom);

        $this->assertTrue(app(DalionSettings::class)->isComplete(), 'A failed load changes nothing.');
    }

    public function test_a_saved_choice_that_left_the_1c_list_is_still_offered_and_kept(): void
    {
        $this->complete1C();
        $this->fake1C(null, ['Catalog_Фирмы' => [['Ref_Key' => 'c1b2c3d4-0000-0000-0000-000000000002', 'Description' => 'ICETEC', 'DeletionMark' => false]]]);

        $this->page()->call('loadLists')
            ->assertSee(__('dalion.not_in_list', ['name' => 'Основная фирма']))
            ->call('saveChoices')
            ->assertHasNoErrors();

        $this->assertSame(['id' => $this->mainFirm, 'name' => 'Основная фирма'], app(DalionSettings::class)->reference('firm'));
    }
}
