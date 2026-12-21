<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_selection_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('option_group_id')->nullable();
            $table->unsignedBigInteger('offer_line_id')->nullable();
            $table->string('event', 20);
            $table->string('actor', 12);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('channel', 12)->nullable();
            $table->text('note')->nullable();
            $table->text('evidence_note')->nullable();
            $table->unsignedInteger('selection_revision')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index('offer_line_id');
            $table->index(['offer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_selection_events');
    }
};
