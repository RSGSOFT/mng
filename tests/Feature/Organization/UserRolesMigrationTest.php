<?php

namespace Tests\Feature\Organization;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The move from one role per person plus department rights to several roles and one department per
 * person. Without RefreshDatabase: SQLite rebuilds a table on some changes and that must not happen
 * inside a transaction, so every case gets its own in-memory database.
 */
class UserRolesMigrationTest extends TestCase
{
    /**
     * @return array<string, array{string, string|null, string|null, list<UserRole>}>
     */
    public static function people(): array
    {
        return [
            'admin' => ['admin', null, null, [UserRole::Admin]],
            'sales' => ['sales', null, null, [UserRole::Operator]],
            'sales who heads the department' => ['sales', 'sales', 'head', [UserRole::Manager, UserRole::Operator]],
            'finance' => ['finance', null, null, [UserRole::Financist]],
            'stock manager' => ['stock_manager', 'warehouse', 'specialist', [UserRole::WarehouseOperator]],
            'head of management' => ['staff', 'management', 'head', [UserRole::Director]],
            'purchase' => ['staff', 'purchase', 'specialist', [UserRole::ImportManager]],
            'logistics' => ['staff', 'logistics', 'head', [UserRole::ExportManager]],
            'viewer' => ['staff', 'sales', 'viewer', []],
            'staff without a department' => ['staff', null, null, []],
        ];
    }

    /**
     * @param  list<UserRole>  $expected
     */
    #[DataProvider('people')]
    public function test_old_roles_and_memberships_become_roles(string $oldRole, ?string $department, ?string $departmentRole, array $expected): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $user = User::factory()->withoutRoles()->create();
        $migration = require database_path('migrations/2026_12_21_000200_create_user_roles_table.php');
        $departments = require database_path('migrations/2026_12_21_000300_add_department_to_users_table.php');
        $departments->down();
        $migration->down();
        DB::table('users')->where('id', $user->id)->update(['role' => $oldRole]);

        if ($department !== null) {
            DB::table('department_user')->insert(['user_id' => $user->id, 'department_id' => DB::table('departments')->where('code', 'it')->value('id'), 'role' => 'viewer', 'is_primary' => false]);
            DB::table('department_user')->insert(['user_id' => $user->id, 'department_id' => DB::table('departments')->where('code', $department)->value('id'), 'role' => $departmentRole, 'is_primary' => true]);
        }

        $migration->up();
        $departments->up();

        $converted = User::query()->findOrFail($user->id);
        $this->assertEqualsCanonicalizing($expected, $converted->roles());
        $this->assertSame($department, $converted->department?->code, 'The primary department stays.');
        $this->assertFalse(Schema::hasTable('department_user'));
        $this->assertFalse(Schema::hasColumn('users', 'role'));
    }
}
