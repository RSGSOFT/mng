<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('telegram_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('message_id');
            $table->string('kind', 20);
            $table->unsignedBigInteger('edit_date')->default(0);
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('received_at')->useCurrent();
            $table->index('lead_id');
            $table->index('telegram_contact_id');
            $table->unique(['telegram_chat_id', 'message_id', 'kind', 'edit_date'], 'tg_messages_chat_msg_kind_edit_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_messages');
    }
};
