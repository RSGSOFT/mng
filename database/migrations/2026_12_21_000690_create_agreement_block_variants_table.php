<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_block_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained('agreement_blocks')->restrictOnDelete();
            $table->string('locale', 5);
            $table->string('name', 255);
            $table->string('title', 255)->nullable();
            $table->longText('body');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();
            $table->index(['block_id', 'locale', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_block_variants');
    }
};
