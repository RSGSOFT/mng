<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onec_outbox', function (Blueprint $table) {
            $table->id();
            SchemaColumns::ascii($table->char('event_id', 36));
            $table->string('event_type', 32);
            $table->string('aggregate_type', 16);
            $table->unsignedBigInteger('aggregate_id');
            $table->char('aggregate_uuid', 36);
            $table->unsignedInteger('aggregate_version')->default(1);
            $table->foreignId('customer_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->string('feed', 10);
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->string('status', 16);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->timestamp('first_delivered_at')->nullable();
            $table->timestamp('last_delivered_at')->nullable();
            $table->timestamp('acked_at')->nullable();
            $table->string('ack_result', 16)->nullable();
            $table->json('ack_payload')->nullable();
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->string('onec_number', 40)->nullable();
            $table->string('posting_status', 10)->nullable();
            $table->timestamp('posting_updated_at')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamp('created_at')->nullable();
            $table->index('event_type');
            $table->unique('event_id');
            $table->index(['customer_id', 'status']);
            $table->index(['aggregate_type', 'aggregate_id', 'status']);
            $table->index(['feed', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onec_outbox');
    }
};
