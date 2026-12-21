<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->constrained('tender_lots')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 60)->nullable();
            $table->string('name', 255);
            $table->string('unit_code', 20)->nullable();
            $table->unsignedTinyInteger('unit_precision')->default(3);
            $table->decimal('quantity', 15, 3);
            $table->text('specification')->nullable();
            $table->boolean('alternatives_allowed')->default(false);
            $table->date('required_by')->nullable();
            $table->string('hs_code', 10)->nullable();
            $table->bigInteger('target_price_minor')->nullable();
            $table->timestamps();
            $table->index('item_id');
            $table->index(['lot_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_items');
    }
};
