<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_batches', function (Blueprint $table) {
            $table->id();
            SchemaColumns::ascii($table->char('batch_id', 36));
            $table->foreignId('integration_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('endpoint', 20);
            $table->string('mode', 10)->nullable();
            SchemaColumns::ascii($table->char('snapshot_id', 36)->nullable());
            $table->unsignedSmallInteger('snapshot_part')->nullable();
            $table->unsignedSmallInteger('snapshot_total_parts')->nullable();
            $table->string('status', 15);
            $table->char('payload_hash', 64);
            $table->unsignedInteger('record_count')->default(0);
            $table->unsignedInteger('accepted_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->json('counts')->nullable();
            $table->json('rejected')->nullable();
            $table->json('errors')->nullable();
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body');
            $table->json('source')->nullable();
            $table->string('ip', 45)->nullable();
            SchemaColumns::ascii($table->char('request_id', 36)->nullable());
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('reprocessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('received_at');
            $table->index('snapshot_id');
            $table->unique('batch_id');
            $table->index(['status', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_batches');
    }
};
