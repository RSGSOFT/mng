<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solution_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->json('names');
            $table->json('descriptions')->nullable();
            $table->string('business_type', 40)->nullable();
            $table->text('qualifying_questions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('code');
            $table->index(['is_active', 'business_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solution_templates');
    }
};
