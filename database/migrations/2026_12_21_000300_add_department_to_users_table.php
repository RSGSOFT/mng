<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One department per employee, a label without rights (rsg-mng, 2026-11-20): the primary
     * membership (otherwise the oldest one) becomes users.department_id; heads, specialists and
     * viewers disappear.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('position')->constrained()->nullOnDelete();
        });

        $memberships = DB::table('department_user')
            ->join('users', 'users.id', '=', 'department_user.user_id')
            ->where('users.type', 'internal')
            ->orderByDesc('department_user.is_primary')
            ->orderBy('department_user.id')
            ->get(['department_user.user_id', 'department_user.department_id'])
            ->unique('user_id');

        foreach ($memberships as $membership) {
            DB::table('users')->where('id', $membership->user_id)->update(['department_id' => $membership->department_id]);
        }

        Schema::drop('department_user');
    }

    /** Everyone comes back as a specialist of their one department. */
    public function down(): void
    {
        Schema::create('department_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'is_primary']);
            $table->unique(['department_id', 'user_id']);
        });

        $now = now();
        $rows = DB::table('users')->whereNotNull('department_id')->get(['id', 'department_id'])
            ->map(fn (object $user): array => ['department_id' => $user->department_id, 'user_id' => $user->id, 'role' => 'specialist', 'is_primary' => true, 'created_at' => $now, 'updated_at' => $now]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });

        foreach ($rows->chunk(200) as $chunk) {
            DB::table('department_user')->insert($chunk->values()->all());
        }
    }
};
