<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_off_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('act_id')->constrained('stock_off_acts')->restrictOnDelete();
            $table->unsignedInteger('position')->default(1);
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->boolean('is_serialized')->default(false);
            $table->decimal('quantity', 15, 3)->default(0);
            $table->foreignId('receipt_line_id')->nullable()->constrained('goods_receipt_lines')->restrictOnDelete();
            $table->bigInteger('unit_cost_minor')->nullable();
            $table->bigInteger('value_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index('receipt_line_id');
            $table->index('item_id');
            $table->index(['act_id', 'position']);
        });

        SchemaChecks::add('stock_off_lines', [
            'stock_off_lines_qty_chk' => 'quantity >= 0',
            'stock_off_lines_cost_chk' => 'unit_cost_minor is null or unit_cost_minor >= 0',
            'stock_off_lines_value_chk' => 'value_minor is null or value_minor >= 0',
            'stock_off_lines_currency_chk' => '(value_minor is null) = (currency is null)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_off_lines');
    }
};
