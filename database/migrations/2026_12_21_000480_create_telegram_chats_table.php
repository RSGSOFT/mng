<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_chats', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('chat_id');
            $table->string('type', 20);
            $table->string('title', 255)->nullable();
            $table->string('username', 64)->nullable();
            $table->string('bot_status', 20)->default('member');
            $table->unsignedInteger('member_count')->nullable();
            $table->timestamp('members_refreshed_at')->nullable();
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_message_at')->nullable();
            $table->bigInteger('last_from_id')->nullable();
            $table->boolean('last_from_is_bot')->default(false);
            $table->string('last_from_name', 255)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('merged_into_id')->nullable()->constrained('telegram_chats')->nullOnDelete();
            $table->timestamps();
            $table->string('purpose', 30)->default('customer');
            $table->boolean('assistant_enabled')->default(false);
            $table->timestamp('assistant_paused_until')->nullable();
            $table->char('assistant_locale', 2)->nullable();
            $table->index('purpose');
            $table->index('merged_into_id');
            $table->index('lead_id');
            $table->index('customer_id');
            $table->unique('chat_id');
            $table->index(['type', 'bot_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_chats');
    }
};
