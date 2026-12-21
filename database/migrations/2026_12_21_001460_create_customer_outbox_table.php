<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('partners')->restrictOnDelete();
            $table->string('reason', 20);
            $table->foreignId('queued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('queued_at')->useCurrent();
            $table->timestamp('first_delivered_at')->nullable();
            $table->timestamp('last_delivered_at')->nullable();
            $table->unsignedInteger('delivery_count')->default(0);
            $table->timestamp('acked_at')->nullable();
            $table->string('ack_status', 10)->nullable();
            SchemaColumns::ascii($table->char('ack_external_id', 36)->nullable());
            $table->json('ack_error')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->string('superseded_reason', 30)->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'id']);
            $table->index(['acked_at', 'superseded_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_outbox');
    }
};
