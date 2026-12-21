<?php

namespace Tests\Feature\Organization;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The move from one role per person plus department rights to several roles per person. */
class UserRolesMigrationTest extends TestCase
{
    use RefreshDatabase;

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
        $user = User::factory()->withoutRoles()->create();
        $migration = require database_path('migrations/2026_12_21_000200_create_user_roles_table.php');
        $migration->down();
        DB::table('users')->where('id', $user->id)->update(['role' => $oldRole]);

        if ($department !== null) {
            DB::table('department_user')->insert(['user_id' => $user->id, 'department_id' => DB::table('departments')->where('code', $department)->value('id'), 'role' => $departmentRole, 'is_primary' => true]);
        }

        $migration->up();

        $this->assertEqualsCanonicalizing($expected, User::query()->findOrFail($user->id)->roles());
        $this->assertFalse(Schema::hasColumn('users', 'role'));
    }
}
