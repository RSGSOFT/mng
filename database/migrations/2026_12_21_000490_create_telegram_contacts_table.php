<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_contacts', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('telegram_user_id');
            $table->string('first_name', 120)->nullable();
            $table->string('last_name', 120)->nullable();
            $table->string('username', 64)->nullable();
            $table->string('language_code', 10)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->string('phone', 20)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->char('locale', 2)->nullable();
            $table->string('registration_state', 20)->default('none');
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('assistant_blocked_at')->nullable();
            $table->timestamps();
            $table->index('contact_id');
            $table->index('user_id');
            $table->index('username');
            $table->index('phone');
            $table->unique('telegram_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_contacts');
    }
};
