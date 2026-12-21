<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adjustment_id')->constrained('stock_adjustments')->restrictOnDelete();
            $table->unsignedInteger('position')->default(1);
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->string('serial_raw', 100)->nullable();
            $table->string('serial_normalized', 64)->nullable();
            $table->foreignId('old_item_serial_id')->nullable()->constrained('item_serials')->restrictOnDelete();
            $table->foreignId('new_item_serial_id')->nullable()->constrained('item_serials')->restrictOnDelete();
            $table->foreignId('delivery_line_id')->nullable()->constrained('delivery_lines')->restrictOnDelete();
            $table->string('old_serial_outcome', 12)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index('item_id');
            $table->index(['adjustment_id', 'position']);
            $table->index('old_item_serial_id');
            $table->index('new_item_serial_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_lines');
    }
};
