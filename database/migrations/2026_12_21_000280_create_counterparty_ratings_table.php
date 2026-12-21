<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counterparty_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counterparty_id')->constrained('counterparties')->cascadeOnDelete();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->boolean('on_time')->nullable();
            $table->unsignedTinyInteger('quality');
            $table->unsignedTinyInteger('communication');
            $table->unsignedTinyInteger('documents');
            $table->text('comment')->nullable();
            $table->foreignId('rated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['counterparty_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counterparty_ratings');
    }
};
