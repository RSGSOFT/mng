<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 3)->default(1);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index('item_id');
            $table->unique(['lead_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_items');
    }
};
