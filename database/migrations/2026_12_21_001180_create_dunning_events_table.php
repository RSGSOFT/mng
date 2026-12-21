<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Spec 06 7.14 / BR-AC.17: one reminder per schedule item, stage and channel (idempotent).
        Schema::create('dunning_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_item_id')->constrained('payment_schedule_items')->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('partners')->restrictOnDelete();
            $table->string('stage', 10);
            $table->string('channel', 10);
            $table->string('recipient', 255)->nullable();
            $table->string('locale', 5)->nullable();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->char('currency', 3);
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();
            $table->unique(['schedule_item_id', 'stage', 'channel']);
            $table->index(['order_id', 'stage']);
            $table->index('customer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dunning_events');
    }
};
