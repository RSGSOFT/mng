<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counterparty_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counterparty_id')->constrained('counterparties')->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('position', 120)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('telegram', 64)->nullable();
            $table->string('preferred_locale', 5)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index('counterparty_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counterparty_contacts');
    }
};
