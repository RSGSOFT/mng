<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbound_batch_id')->nullable()->constrained('inbound_batches')->nullOnDelete();
            $table->string('direction', 10);
            $table->string('level', 10);
            $table->string('method', 10);
            $table->string('path', 255);
            $table->unsignedSmallInteger('http_status');
            $table->unsignedInteger('duration_ms');
            SchemaColumns::ascii($table->char('request_id', 36)->nullable());
            $table->string('token_prefix', 12)->nullable();
            $table->string('error_code', 40)->nullable();
            $table->string('message', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('inbound_batch_id');
            $table->index('created_at');
            $table->index('request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
    }
};
