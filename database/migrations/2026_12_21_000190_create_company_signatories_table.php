<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_signatories', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 255);
            $table->string('position', 255);
            $table->string('basis', 255)->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_signatories');
    }
};
