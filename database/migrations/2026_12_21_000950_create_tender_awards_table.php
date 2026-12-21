<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->restrictOnDelete();
            $table->foreignId('lot_id')->constrained('tender_lots')->restrictOnDelete();
            $table->foreignId('bid_id')->constrained('tender_bids')->restrictOnDelete();
            $table->foreignId('bid_lot_id')->constrained('tender_bid_lots')->restrictOnDelete();
            $table->foreignId('comparison_id')->nullable()->constrained('tender_comparisons')->nullOnDelete();
            $table->foreignId('counterparty_id')->constrained('counterparties')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->bigInteger('landed_cost_minor');
            $table->char('evaluation_currency', 3);
            $table->unsignedSmallInteger('rank_at_proposal')->nullable();
            $table->text('justification')->nullable();
            $table->string('status', 12);
            $table->json('required_levels');
            $table->unsignedBigInteger('active_lot_id')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('proposed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('accept_due_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->text('decline_reason')->nullable();
            $table->text('acceptance_note')->nullable();
            $table->foreignId('acceptance_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('counterparty_id');
            $table->index('bid_id');
            $table->index('lot_id');
            $table->index('comparison_id');
            $table->index(['tender_id', 'status']);
            $table->unique('active_lot_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_awards');
    }
};
