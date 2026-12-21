<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requisition_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->text('body');
            $table->string('audience', 10)->default('shared');
            $table->timestamp('created_at')->nullable();
            $table->index('requisition_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requisition_comments');
    }
};
