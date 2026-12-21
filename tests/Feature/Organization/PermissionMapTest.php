<?php

namespace Tests\Feature\Organization;

use App\Authorization\PermissionMap;
use App\Enums\DataScope;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionMapTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{UserRole, string, DataScope|null}>
     */
    public static function roleGrants(): array
    {
        return [
            'operator updates every customer' => [UserRole::Operator, 'customers.update', DataScope::All],
            'operator does not cancel orders' => [UserRole::Operator, 'orders.cancel', null],
            'manager cancels orders' => [UserRole::Manager, 'orders.cancel', DataScope::All],
            'financist cannot update customers' => [UserRole::Financist, 'customers.update', null],
            'financist sets commercial terms' => [UserRole::Financist, 'customers.commercial_terms', DataScope::All],
            'cashier sees the catalogue' => [UserRole::Cashier, 'catalog.view', DataScope::All],
            'cashier does not see customers' => [UserRole::Cashier, 'customers.view', null],
            'admin manages departments' => [UserRole::Admin, 'departments.manage', DataScope::All],
            'manager does not manage departments' => [UserRole::Manager, 'departments.manage', null],
            'unknown ability is denied' => [UserRole::Admin, 'nothing.here', null],
        ];
    }

    #[DataProvider('roleGrants')]
    public function test_role_grants(UserRole $role, string $ability, ?DataScope $expected): void
    {
        $this->assertSame($expected, PermissionMap::scopeFor(User::factory()->role($role)->create(), $ability));
    }

    public function test_several_roles_add_up(): void
    {
        $user = User::factory()->roles(UserRole::Operator, UserRole::Accountant)->create();

        $this->assertTrue(PermissionMap::allows($user, 'orders.create'), 'From the operator role.');
        $this->assertTrue(PermissionMap::allows($user, 'payments.record'), 'From the accountant role.');
        $this->assertFalse(PermissionMap::allows($user, 'payments.approve'), 'From neither.');
        $this->assertTrue($user->hasRole(UserRole::Accountant));
        $this->assertTrue($user->hasRole(UserRole::Cashier, UserRole::Operator), 'Any of the roles.');
        $this->assertFalse($user->hasRole(UserRole::Admin));
    }

    public function test_every_role_in_the_map_exists(): void
    {
        foreach (config('permissions.abilities') as $ability => $grants) {
            foreach (array_keys($grants) as $role) {
                $this->assertNotNull(UserRole::tryFrom($role), "{$ability} names the unknown role {$role}.");
            }
        }
    }

    public function test_departments_give_no_rights(): void
    {
        $user = User::factory()->withoutRoles()->inDepartment('sales')->create();

        foreach (array_keys(config('permissions.abilities')) as $ability) {
            $this->assertNull(PermissionMap::scopeFor($user, $ability), $ability);
        }
    }

    public function test_inactive_users_get_nothing(): void
    {
        $this->assertNull(PermissionMap::scopeFor(User::factory()->manager()->inactive()->create(), 'customers.view'));
    }

    public function test_portal_users_never_match_internal_grants(): void
    {
        $portal = User::factory()->portal()->create();
        $portal->roleAssignments()->create(['role' => UserRole::Manager]);

        $this->assertNull(PermissionMap::scopeFor($portal->fresh(), 'customers.view'));
    }
}
