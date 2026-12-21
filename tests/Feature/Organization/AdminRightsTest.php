<?php

namespace Tests\Feature\Organization;

use App\Authorization\PermissionMap;
use App\Enums\DataScope;
use App\Enums\UserRole;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner decision 2026-12-21: an administrator opens and sees everything and manages the settings, but
 * approves or changes business records only when they also hold a business role.
 */
class AdminRightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_sees_everything(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (array_keys(config('permissions.abilities')) as $ability) {
            if (str_ends_with($ability, '.view')) {
                $this->assertSame(DataScope::All, PermissionMap::scopeFor($admin, $ability), "Admin cannot open {$ability}.");
            }
        }

        $this->assertTrue(PermissionMap::allows($admin, 'settings.manage'));
    }

    public function test_an_admin_without_a_business_role_changes_and_approves_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create();

        $this->assertTrue($admin->can('view', $order));

        foreach (['confirm', 'cancel'] as $ability) {
            $this->assertFalse($admin->can($ability, $order), $ability);
        }

        foreach ([Order::class, Offer::class, Payment::class] as $model) {
            $this->assertFalse($admin->can('create', $model), $model);
        }

        foreach (['offers.approve', 'tenders.approve', 'tenders.ceo_approve', 'payments.approve', 'agreements.approve', 'stock.adjust_approve', 'invoices.void_approve'] as $ability) {
            $this->assertArrayHasKey($ability, config('permissions.abilities'));
            $this->assertNull(PermissionMap::scopeFor($admin, $ability), $ability);
        }
    }

    public function test_an_admin_who_is_also_a_director_approves(): void
    {
        $user = User::factory()->roles(UserRole::Admin, UserRole::Director)->create();

        $this->assertTrue(PermissionMap::allows($user, 'settings.manage'));
        $this->assertTrue(PermissionMap::allows($user, 'tenders.ceo_approve'));
        $this->assertTrue($user->can('cancel', Order::factory()->create()));
    }

    public function test_an_inactive_admin_has_no_ability(): void
    {
        $admin = User::factory()->admin()->inactive()->create();

        foreach (array_keys(config('permissions.abilities')) as $ability) {
            $this->assertNull(PermissionMap::scopeFor($admin, $ability), "Inactive admin still has {$ability}.");
        }
    }
}
