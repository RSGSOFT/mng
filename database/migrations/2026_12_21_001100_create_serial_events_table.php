<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_serial_id')->constrained()->restrictOnDelete();
            $table->string('event', 20);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->unsignedBigInteger('warehouse_from_id')->nullable();
            $table->unsignedBigInteger('warehouse_to_id')->nullable();
            $table->string('document_type', 24)->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('line_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('causer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('import_batch_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['document_type', 'document_id']);
            $table->index(['item_serial_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_events');
    }
};
