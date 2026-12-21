<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries')->restrictOnDelete();
            $table->foreignId('order_line_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->boolean('is_serialized')->default(false);
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('returned_qty', 15, 3)->default(0);
            // Spec 06 section 33: the cell a non-serialized line is picked from.
            $table->foreignId('cell_id')->nullable()->constrained('warehouse_cells')->restrictOnDelete();
            $table->timestamps();
            $table->index('item_id');
            $table->index('order_line_id');
            $table->index(['delivery_id', 'position']);
        });

        SchemaChecks::add('delivery_lines', [
            'delivery_lines_qty_chk' => '((`quantity` >= 0) and (`returned_qty` <= `quantity`))',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_lines');
    }
};
