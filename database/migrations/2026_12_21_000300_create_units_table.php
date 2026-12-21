<?php

use App\Support\SchemaChecks;
use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16);
            $table->string('name', 64);
            $table->unsignedTinyInteger('precision')->default(0);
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
            $table->unique('code');
        });

        SchemaChecks::add('units', [
            'units_precision_chk' => '(`precision` <= 3)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
