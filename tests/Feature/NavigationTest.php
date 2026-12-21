<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS_CHILDREN = [
        'nav.settings_appearance',
        'nav.settings_company',
        'nav.settings_integrations',
        'nav.settings_telegram',
    ];

    public function test_admin_sees_the_settings_group_with_its_children(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-group="settings"', false)
            ->assertSee('aria-controls="nav-group-settings"', false)
            ->assertSee('id="nav-group-settings"', false)
            ->assertSee(__('nav.settings'))
            ->assertSee(route('settings.appearance'), false);

        foreach (self::SETTINGS_CHILDREN as $key) {
            $response->assertSee(__($key));
        }
    }

    /**
     * The administrator may open and see everything, so every section and every built page of the
     * sidebar is shown to them.
     */
    public function test_admin_sees_every_section_and_page_of_the_sidebar(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk();

        foreach (config('navigation.sections') as $section) {
            $response->assertSee(__($section['label']));

            foreach ($section['items'] as $item) {
                foreach ([$item, ...($item['children'] ?? [])] as $entry) {
                    // Moving goods between cells is warehouse work, not a page to look at.
                    if (isset($entry['route']) && ! ($entry['soon'] ?? false) && $entry['route'] !== 'cells.move') {
                        $response->assertSee('href="'.route($entry['route']).'"', false);
                    }
                }
            }
        }
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_do_not_see_the_settings_group(UserRole $role): void
    {
        $response = $this->actingAs(User::factory()->role($role)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-nav-group="settings"', false)
            ->assertDontSee(route('settings.appearance'), false);

        foreach (['nav.settings', ...self::SETTINGS_CHILDREN] as $key) {
            $response->assertDontSee(__($key));
        }

        // Hiding the link is cosmetic; the route itself stays admin-only.
        $this->get(route('settings.appearance'))->assertForbidden();
    }

    public function test_group_is_collapsed_when_no_child_is_active(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertSeeInOrder(['data-nav-group="settings"', 'aria-expanded="false"', 'aria-controls="nav-group-settings"', 'x-cloak'], false);
    }

    public function test_active_child_expands_the_group_and_is_highlighted(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.appearance'))
            ->assertOk()
            ->assertSeeInOrder(['data-nav-group="settings"', 'aria-expanded="true"', 'aria-controls="nav-group-settings"'], false)
            ->assertSeeInOrder(['id="nav-group-settings"', 'href="'.route('settings.appearance').'"', 'aria-current="page"', 'bg-brand-600'], false);
    }

    public function test_notification_settings_are_personal_not_an_admin_setting(): void
    {
        // Roadmap step 4: per-user preferences replace the planned admin "notifications" setting.
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertSee(route('settings.telegram'), false)
            ->assertSee('data-notification-bell', false);
    }

    public function test_top_level_modules_use_the_same_definition(): void
    {
        $this->actingAs(User::factory()->operator()->create())
            ->get(route('dashboard'))
            ->assertSeeInOrder([__('nav.overview'), __('nav.dashboard'), __('nav.sales'), __('nav.customers'), __('nav.agreements'), __('nav.catalog_section')])
            ->assertDontSee(__('nav.administration'));
    }

    #[DataProvider('priceMenuDesigners')]
    public function test_admins_and_managers_design_price_tags_and_manage_price_checkers(UserRole $role): void
    {
        $this->actingAs(User::factory()->role($role)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['data-nav-group="catalog"', 'data-nav-group="price-tags"', route('labels.print'), route('settings.label-templates'), 'data-nav-group="price-checkers"', route('settings.price-checkers'), route('settings.price-checker-design')], false);

        $this->get(route('settings.label-templates'))->assertOk();
        $this->get(route('settings.price-checkers'))->assertOk();
        $this->get(route('settings.price-checker-design'))->assertOk();
    }

    #[DataProvider('priceTagPrinters')]
    public function test_other_catalogue_roles_only_print_price_tags(UserRole $role): void
    {
        // One visible child: the group is shown as a plain link, not as a group to open.
        $this->actingAs(User::factory()->role($role)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('nav.catalog_section'))
            ->assertSee('href="'.route('labels.print').'"', false)
            ->assertSee(__('nav.label_print'))
            ->assertDontSee('data-nav-group="price-tags"', false)
            ->assertDontSee('data-nav-group="price-checkers"', false)
            ->assertDontSee(route('settings.label-templates'), false)
            ->assertDontSee(route('settings.price-checkers'), false);

        $this->get(route('labels.print'))->assertOk();
        $this->get(route('settings.label-templates'))->assertForbidden();
        $this->get(route('settings.price-checkers'))->assertForbidden();
        $this->get(route('settings.price-checker-design'))->assertForbidden();
    }

    public function test_the_ai_assistant_section_is_shown_to_those_who_manage_its_knowledge(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([__('nav.sales'), __('kb.nav.section'), 'href="'.route('assistant.articles').'"', 'href="'.route('assistant.gaps').'"', 'href="'.route('assistant.directory').'"', __('nav.catalog_section')], false);

        $this->actingAs(User::factory()->operator()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(__('kb.nav.section'))
            ->assertDontSee(route('assistant.articles'), false);
    }

    public function test_a_user_without_catalogue_access_sees_no_catalogue_section(): void
    {
        $this->actingAs(User::factory()->withoutRoles()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('nav.overview'))
            ->assertDontSee(__('nav.catalog_section'))
            ->assertDontSee(route('labels.print'), false);
    }

    public function test_the_warehouse_section_follows_the_way_goods_move(): void
    {
        $this->actingAs(User::factory()->warehouseOperator()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([__('nav.overview'), __('nav.catalog_section'), __('nav.warehouse_section'), route('goods-receipts.index'), route('cells.index'), route('cells.move'), route('packaging.index'), route('delivery-notes.index'), route('stock-off.index')], false)
            ->assertDontSee(__('nav.accounting_section'))
            ->assertDontSee(__('nav.administration'));
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function priceMenuDesigners(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'manager' => [UserRole::Manager],
        ];
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function priceTagPrinters(): array
    {
        return [
            'sales' => [UserRole::Operator],
            'finance' => [UserRole::Financist],
            'accountant' => [UserRole::Accountant],
            'stock manager' => [UserRole::WarehouseOperator],
        ];
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'sales' => [UserRole::Operator],
            'cashier' => [UserRole::Cashier],
        ];
    }

    /**
     * Spec 06 7.9 / 7.8: managers and finance reach Company and Agreement templates only.
     *
     * @return array<string, array{UserRole}>
     */
    public static function businessSettingsRoles(): array
    {
        return [
            'manager' => [UserRole::Manager],
            'finance' => [UserRole::Financist],
        ];
    }

    #[DataProvider('businessSettingsRoles')]
    public function test_managers_and_finance_see_only_the_business_settings(UserRole $role): void
    {
        $this->actingAs(User::factory()->role($role)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-group="settings"', false)
            ->assertSee(route('settings.company'), false)
            ->assertSee(route('settings.agreement-templates'), false)
            ->assertDontSee(route('settings.appearance'), false)
            ->assertDontSee(route('settings.integrations'), false)
            ->assertDontSee(__('nav.settings_telegram'));

        $this->get(route('settings.appearance'))->assertForbidden();
    }
}
