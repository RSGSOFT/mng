<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Telegram assistant: one row per conversation; its texts are in assistant_messages.
        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_chat_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('message_thread_id')->nullable();
            $table->foreignId('telegram_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('open');
            $table->string('topic', 30)->nullable();
            $table->char('locale', 2)->nullable();
            $table->text('summary')->nullable();
            $table->unsignedInteger('summarised_until_id')->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->foreignId('handed_off_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handed_off_at')->nullable();
            $table->string('handoff_reason', 40)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['telegram_chat_id', 'status', 'last_message_at'], 'assistant_conv_chat_status_last_index');
            $table->index(['status', 'last_message_at']);
            $table->index('customer_id');
            $table->index('lead_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_conversations');
    }
};
