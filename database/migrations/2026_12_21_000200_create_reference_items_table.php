<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_items', function (Blueprint $table) {
            $table->id();
            $table->string('list', 30);
            $table->string('code', 60);
            $table->json('names');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('source', 10)->default('admin');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['list', 'is_active', 'sort_order']);
            $table->unique(['list', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_items');
    }
};
