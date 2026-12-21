<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solution_template_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solution_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('necessity', 20)->default('required');
            $table->decimal('quantity', 18, 3)->default(1);
            $table->string('quantity_basis', 30)->default('fixed');
            $table->string('note', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['solution_template_id', 'sort_order']);
            $table->index('item_id');
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solution_template_lines');
    }
};
