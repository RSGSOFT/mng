<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_destination_id')->constrained()->cascadeOnDelete();
            $table->string('event', 60);
            $table->string('event_key', 190);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->bigInteger('chat_id');
            $table->unsignedInteger('message_thread_id')->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('parts')->default(1);
            $table->char('message_hash', 64)->nullable();
            $table->string('error', 40)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->unique(['telegram_destination_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_posts');
    }
};
