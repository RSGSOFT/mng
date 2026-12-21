<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->boolean('is_active')->default(true);
            SchemaColumns::ascii($table->char('external_id', 36));
            $table->string('external_code', 50)->nullable();
            $table->string('external_version', 64)->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->char('external_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('external_deleted_at')->nullable();
            SchemaColumns::ascii($table->char('last_seen_snapshot_id', 36)->nullable());
            $table->timestamps();
            $table->index('last_seen_snapshot_id');
            $table->index('external_code');
            $table->unique('external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
