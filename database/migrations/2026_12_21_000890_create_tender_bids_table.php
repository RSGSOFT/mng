<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_bids', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('tender_id')->constrained()->restrictOnDelete();
            $table->foreignId('counterparty_id')->constrained('counterparties')->restrictOnDelete();
            $table->foreignId('invitation_id')->constrained('tender_invitations')->restrictOnDelete();
            $table->unsignedSmallInteger('round_no')->default(1);
            $table->unsignedSmallInteger('version');
            $table->string('status', 16);
            $table->string('channel', 10);
            $table->foreignId('link_id')->nullable()->constrained('tender_invitation_links')->nullOnDelete();
            $table->char('submission_uuid', 36)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('currency', 3);
            $table->date('valid_until')->nullable();
            $table->unsignedSmallInteger('payment_days')->nullable();
            $table->unsignedSmallInteger('prepayment_bp')->default(0);
            $table->boolean('subcontracting')->default(false);
            $table->string('subcontractor_name', 255)->nullable();
            $table->text('notes')->nullable();
            $table->text('exclusions')->nullable();
            $table->boolean('conditions_accepted')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->boolean('needs_confirmation')->default(false);
            $table->text('correction_reason')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('disqualified_at')->nullable();
            $table->foreignId('disqualified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('disqualification_reason')->nullable();
            $table->timestamps();
            $table->index('link_id');
            $table->index('invitation_id');
            $table->index('counterparty_id');
            $table->unique('submission_uuid');
            $table->unique('uuid');
            $table->index(['tender_id', 'status']);
            $table->unique(['tender_id', 'counterparty_id', 'round_no', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_bids');
    }
};
