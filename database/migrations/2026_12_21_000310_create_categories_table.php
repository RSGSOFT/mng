<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            SchemaColumns::ascii($table->char('external_id', 36)->nullable());
            $table->string('external_code', 50)->nullable();
            $table->string('external_version', 64)->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->char('external_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('external_deleted_at')->nullable();
            SchemaColumns::ascii($table->char('last_seen_snapshot_id', 36)->nullable());
            $table->timestamps();
            $table->boolean('portal_visible')->default(true);
            $table->json('portal_names')->nullable();
            $table->integer('portal_sort')->default(0);
            $table->index('parent_id');
            $table->index('last_seen_snapshot_id');
            $table->unique('external_id');
            $table->index('external_code');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('categories')) {
            DB::table('categories')->update(['parent_id' => null]);
        }
        Schema::dropIfExists('categories');
    }
};
