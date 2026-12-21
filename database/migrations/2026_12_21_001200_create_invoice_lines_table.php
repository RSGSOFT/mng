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
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_line_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('delivery_line_id')->nullable();
            $table->unsignedSmallInteger('position');
            SchemaColumns::ascii($table->char('item_external_id', 36)->nullable());
            $table->string('sku', 64);
            $table->string('name', 255);
            $table->string('unit_code', 16)->nullable();
            $table->string('unit_name', 64);
            $table->unsignedSmallInteger('tax_rate_bp');
            $table->boolean('is_vat_exempt')->default(false);
            $table->string('accountant_code', 64)->nullable();
            $table->string('class_code', 32)->nullable();
            $table->string('package_code', 32)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedSmallInteger('discount_bp')->default(0);
            $table->unsignedBigInteger('line_net_minor');
            $table->unsignedBigInteger('line_vat_minor');
            $table->unsignedBigInteger('line_gross_minor');
            $table->timestamps();
            $table->index('invoice_id');
            $table->index('class_code');
            $table->index('accountant_code');
            $table->index('order_line_id');
        });

        SchemaChecks::add('invoice_lines', [
            'invoice_lines_qty_chk' => '(`quantity` > 0)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
    }
};
