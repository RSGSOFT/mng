<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only log of what was put into, moved between or taken out of cells.
        Schema::create('cell_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_serial_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('from_cell_id')->nullable()->constrained('warehouse_cells')->restrictOnDelete();
            $table->foreignId('to_cell_id')->nullable()->constrained('warehouse_cells')->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->string('reason', 16);
            $table->string('document_type', 24)->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->foreignId('causer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['from_cell_id', 'created_at']);
            $table->index(['to_cell_id', 'created_at']);
            $table->index('item_serial_id');
            $table->index(['item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cell_movements');
    }
};
