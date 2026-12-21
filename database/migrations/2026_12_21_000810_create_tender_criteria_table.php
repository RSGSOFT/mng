<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('label', 255)->nullable();
            $table->unsignedSmallInteger('weight_bp');
            $table->string('method', 20);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['tender_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_criteria');
    }
};
