<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Old single role (users.role) => new role. "staff" had no rights of its own. */
    private const ROLES = [
        'admin' => 'admin',
        'manager' => 'manager',
        'sales' => 'operator',
        'finance' => 'financist',
        'accountant' => 'accountant',
        'stock_manager' => 'warehouse_operator',
        'service_engineer' => 'service_engineer',
    ];

    /** Old membership (department code:role) => new role. Viewers get no role. */
    private const DEPARTMENTS = [
        'management:head' => 'director',
        'sales:head' => 'manager',
        'sales:specialist' => 'operator',
        'finance:head' => 'financist',
        'finance:specialist' => 'accountant',
        'warehouse:head' => 'warehouse_operator',
        'warehouse:specialist' => 'warehouse_operator',
        'service:head' => 'service_engineer',
        'service:specialist' => 'service_engineer',
        'purchase:head' => 'import_manager',
        'purchase:specialist' => 'import_manager',
        'logistics:head' => 'export_manager',
        'logistics:specialist' => 'export_manager',
    ];

    /**
     * Several roles per employee (rsg-mng, 2026-11-20): the single users.role column becomes rows of
     * user_roles, and the rights a person had through a department become a role.
     */
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30);
            $table->timestamps();
            $table->unique(['user_id', 'role']);
            $table->index('role');
        });

        $now = now();
        $rows = [];

        foreach (DB::table('users')->where('type', 'internal')->get(['id', 'role']) as $user) {
            $role = self::ROLES[$user->role] ?? null;

            if ($role !== null) {
                $rows[$user->id.':'.$role] = ['user_id' => $user->id, 'role' => $role, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        $memberships = DB::table('department_user')
            ->join('departments', 'departments.id', '=', 'department_user.department_id')
            ->join('users', 'users.id', '=', 'department_user.user_id')
            ->where('users.type', 'internal')
            ->where('departments.is_active', true)
            ->whereNull('departments.deleted_at')
            ->get(['department_user.user_id', 'departments.code', 'department_user.role']);

        foreach ($memberships as $membership) {
            $role = self::DEPARTMENTS[$membership->code.':'.$membership->role] ?? null;

            if ($role !== null) {
                $rows[$membership->user_id.':'.$role] = ['user_id' => $membership->user_id, 'role' => $role, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach (array_chunk(array_values($rows), 200) as $chunk) {
            DB::table('user_roles')->insert($chunk);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->nullable()->after('password')->index();
        });

        // One role per person again: the first one that existed before; anyone else becomes "staff".
        DB::table('users')->where('type', 'internal')->update(['role' => 'staff']);

        foreach (array_reverse(self::ROLES) as $old => $new) {
            DB::table('users')->where('type', 'internal')
                ->whereIn('id', DB::table('user_roles')->where('role', $new)->select('user_id'))
                ->update(['role' => $old]);
        }

        Schema::dropIfExists('user_roles');
    }
};
