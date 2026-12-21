<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quantity of a non-serialized item lying in a cell (serialized units carry `item_serials.cell_id`).
        Schema::create('cell_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cell_id')->constrained('warehouse_cells')->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->timestamps();
            $table->unique(['cell_id', 'item_id']);
            $table->index('item_id');
        });

        SchemaChecks::add('cell_stocks', [
            'cell_stocks_quantity_chk' => '(`quantity` >= 0)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cell_stocks');
    }
};
