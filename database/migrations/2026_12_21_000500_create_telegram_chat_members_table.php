<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_chat_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('telegram_contact_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->string('source', 20);
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->timestamps();
            $table->index('telegram_contact_id');
            $table->unique(['telegram_chat_id', 'telegram_contact_id'], 'tg_chat_members_chat_contact_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_chat_members');
    }
};
