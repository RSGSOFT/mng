<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->default('internal');
            $table->string('name', 255);
            $table->string('email', 255);
            $table->string('phone', 32)->nullable();
            $table->string('position', 120)->nullable();
            // A label that groups people; it gives no rights (those come from user_roles).
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('locale', 5)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remember_token', 100)->nullable();
            $table->timestamps();
            $table->json('notification_preferences')->nullable();
            // Spec 04 section 16 (2026-10-20): per-user UI choices, e.g. the lead form layout.
            $table->json('ui_preferences')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->index('phone');
            $table->index(['type', 'is_active']);
            $table->unique('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
