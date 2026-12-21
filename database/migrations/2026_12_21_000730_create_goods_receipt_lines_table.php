<?php

use App\Support\SchemaChecks;
use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('goods_receipts')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->boolean('is_serialized')->default(false);
            $table->unsignedBigInteger('return_of_delivery_line_id')->nullable();
            $table->decimal('expected_qty', 15, 3)->nullable();
            $table->decimal('received_qty', 15, 3)->default(0);
            $table->decimal('damaged_qty', 15, 3)->default(0);
            $table->string('condition', 10)->default('good');
            $table->string('discrepancy_reason', 16)->nullable();
            $table->text('note')->nullable();
            // Spec 06 section 33: the cell the received units are put into when the receipt is posted.
            $table->foreignId('cell_id')->nullable()->constrained('warehouse_cells')->restrictOnDelete();
            $table->timestamps();
            SchemaColumns::ascii($table->string('external_line_id', 36)->nullable());
            $table->index('item_id');
            $table->index(['receipt_id', 'position']);
            $table->unique(['receipt_id', 'external_line_id'], 'goods_receipt_lines_receipt_external_unique');
        });

        SchemaChecks::add('goods_receipt_lines', [
            'goods_receipt_lines_qty_chk' => '((`received_qty` >= 0) and (`damaged_qty` >= 0) and (`damaged_qty` <= `received_qty`))',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_lines');
    }
};
