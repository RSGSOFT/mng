<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_feeds', function (Blueprint $table) {
            $table->string('feed', 20);
            $table->timestamp('last_received_at')->nullable();
            SchemaColumns::ascii($table->char('last_batch_id', 36)->nullable());
            $table->timestamp('last_full_snapshot_at')->nullable();
            $table->string('cursor', 255)->nullable();
            $table->timestamps();
            $table->primary('feed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_feeds');
    }
};
