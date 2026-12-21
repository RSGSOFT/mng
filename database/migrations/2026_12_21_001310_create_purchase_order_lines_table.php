<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tender_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 60)->nullable();
            $table->string('name', 255);
            $table->string('unit_code', 20)->nullable();
            $table->unsignedTinyInteger('unit_precision')->default(3);
            $table->decimal('quantity', 15, 3);
            $table->bigInteger('unit_price_minor');
            $table->bigInteger('line_total_minor');
            $table->string('hs_code', 10)->nullable();
            $table->char('country_of_origin', 2)->nullable();
            $table->decimal('gross_weight_kg', 12, 3)->nullable();
            $table->decimal('net_weight_kg', 12, 3)->nullable();
            $table->decimal('volume_m3', 12, 3)->nullable();
            $table->unsignedInteger('packages_count')->nullable();
            $table->string('package_type', 30)->nullable();
            $table->string('weight_source', 14)->default('master');
            $table->string('offered_brand', 120)->nullable();
            $table->string('offered_model', 120)->nullable();
            $table->date('required_by')->nullable();
            $table->timestamps();
            $table->index('tender_item_id');
            $table->index('item_id');
            $table->index(['purchase_order_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
    }
};
