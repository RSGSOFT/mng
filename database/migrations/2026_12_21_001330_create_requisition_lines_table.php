<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requisition_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->foreignId('item_id')->nullable()->constrained();
            $table->foreignId('category_id')->nullable()->constrained('categories');
            $table->string('description', 1000)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->string('unit', 30)->nullable();
            $table->date('needed_by')->nullable();
            $table->foreignId('mapped_item_id')->nullable()->constrained('items');
            $table->foreignId('source_line_id')->nullable()->constrained('requisition_lines')->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index('source_line_id');
            $table->index('mapped_item_id');
            $table->index('category_id');
            $table->index('item_id');
            $table->index('requisition_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requisition_lines');
    }
};
