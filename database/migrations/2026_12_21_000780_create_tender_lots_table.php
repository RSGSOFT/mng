<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['tender_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_lots');
    }
};
