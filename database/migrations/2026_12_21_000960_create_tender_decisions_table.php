<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->restrictOnDelete();
            $table->foreignId('award_id')->nullable()->constrained('tender_awards')->restrictOnDelete();
            $table->foreignId('comparison_id')->nullable()->constrained('tender_comparisons')->restrictOnDelete();
            $table->char('comparison_hash', 64)->nullable();
            $table->json('selected')->nullable();
            $table->string('subject', 12);
            $table->string('level', 10);
            $table->string('decision', 12);
            $table->text('comment')->nullable();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->string('confirmed_via', 10)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('comparison_id');
            $table->index(['tender_id', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_decisions');
    }
};
