<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('chat_id');
            $table->bigInteger('telegram_user_id');
            $table->string('username', 64)->nullable();
            $table->string('first_name', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->timestamp('linked_at')->useCurrent();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamps();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_method', 20)->nullable();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('verify_code_hash', 64)->nullable();
            $table->timestamp('verify_code_expires_at')->nullable();
            $table->unsignedTinyInteger('verify_attempts')->default(0);
            $table->string('force_reason', 500)->nullable();
            $table->index('username');
            $table->unique('user_id');
            $table->index('phone');
            $table->unique('chat_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_links');
    }
};
