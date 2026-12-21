<?php

namespace Tests\Feature\Customers;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Who may do what with a customer. Rights come from roles only: operators and managers work on every
 * customer, whoever the responsible person is; the administrator only looks.
 */
class CustomerPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const ABILITIES = ['view', 'create', 'update', 'changeOwner', 'updateCommercialTerms', 'archive', 'manageContacts'];

    /**
     * Expected results in ABILITIES order.
     *
     * @return array<string, array{string, list<bool>}>
     */
    public static function matrix(): array
    {
        return [
            'admin' => ['admin', [true, false, false, false, false, false, false]],
            'director' => ['director', [true, false, false, true, true, true, false]],
            'manager' => ['manager', [true, true, true, true, true, true, true]],
            'responsible operator' => ['owner', [true, true, true, false, false, false, true]],
            'another operator' => ['other_operator', [true, true, true, false, false, false, true]],
            'finance' => ['finance', [true, false, false, false, true, false, false]],
            'cashier' => ['cashier', [false, false, false, false, false, false, false]],
            'no roles yet' => ['no_roles', [false, false, false, false, false, false, false]],
        ];
    }

    private function actor(string $key, User $owner): User
    {
        return match ($key) {
            'admin' => User::factory()->admin()->create(),
            'director' => User::factory()->director()->create(),
            'manager' => User::factory()->manager()->create(),
            'owner' => $owner,
            'other_operator' => User::factory()->operator()->create(),
            'finance' => User::factory()->financist()->create(),
            'cashier' => User::factory()->cashier()->create(),
            'no_roles' => User::factory()->withoutRoles()->create(),
        };
    }

    /**
     * @param  list<bool>  $expected
     */
    #[DataProvider('matrix')]
    public function test_customer_permission_matrix(string $actorKey, array $expected): void
    {
        $owner = User::factory()->operator()->create();
        $customer = Customer::factory()->ownedBy($owner)->create();
        $actor = $this->actor($actorKey, $owner);

        foreach (self::ABILITIES as $index => $ability) {
            $allowed = $ability === 'create' ? $actor->can('create', Customer::class) : $actor->can($ability, $customer);

            $this->assertSame($expected[$index], $allowed, "{$actorKey} → {$ability}");
        }
    }

    public function test_who_restores_archived_customers(): void
    {
        $customer = Customer::factory()->archived()->create();

        $this->assertTrue(User::factory()->admin()->create()->can('restore', $customer));
        $this->assertTrue(User::factory()->manager()->create()->can('restore', $customer));
        $this->assertFalse(User::factory()->operator()->create()->can('restore', $customer));
        $this->assertFalse(User::factory()->admin()->create()->can('restore', Customer::factory()->create()), 'Nothing to restore on an active customer.');
    }

    public function test_archived_customers_are_read_only_for_everyone(): void
    {
        $customer = Customer::factory()->archived()->create();
        $admin = User::factory()->roles(UserRole::Admin, UserRole::Manager)->create();

        $this->assertTrue($admin->can('view', $customer));
        $this->assertFalse($admin->can('update', $customer));
        $this->assertFalse($admin->can('archive', $customer));
        $this->assertFalse($admin->can('delete', $customer));
    }
}
