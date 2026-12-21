<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_serials', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->string('serial_raw', 100);
            $table->string('serial_normalized', 64);
            $table->string('global_key', 64)->nullable();
            $table->string('status', 16);
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cell_id')->nullable()->constrained('warehouse_cells')->restrictOnDelete();
            $table->string('source', 16);
            $table->unsignedBigInteger('received_receipt_line_id')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('reserved_by_line_type', 24)->nullable();
            $table->unsignedBigInteger('reserved_by_line_id')->nullable();
            $table->timestamp('reserved_at')->nullable();
            $table->unsignedBigInteger('sold_delivery_line_id')->nullable();
            $table->foreignId('sold_order_line_id')->nullable()->constrained('order_lines')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->date('warranty_until')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index('warehouse_id');
            $table->index('sold_order_line_id');
            $table->index('sold_delivery_line_id');
            $table->index('received_receipt_line_id');
            $table->index('status');
            $table->unique('global_key');
            $table->index('serial_normalized');
            $table->unique('uuid');
            $table->index('customer_id');
            $table->index(['reserved_by_line_type', 'reserved_by_line_id']);
            $table->index(['item_id', 'warehouse_id', 'status']);
            $table->unique(['item_id', 'serial_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_serials');
    }
};
