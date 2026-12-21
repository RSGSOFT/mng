<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_off_acts', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->string('status', 12);
            $table->string('reason', 24);
            $table->text('note')->nullable();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_partner_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->string('claim_status', 10)->default('none');
            $table->string('claim_ref', 60)->nullable();
            $table->text('claim_note')->nullable();
            $table->timestamp('claim_settled_at')->nullable();
            $table->json('totals')->nullable();
            $table->string('approval_level', 8)->default('head');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->string('onec_state', 12)->default('not_sent');
            SchemaColumns::ascii($table->string('onec_guid', 36)->nullable());
            $table->string('onec_number', 30)->nullable();
            $table->timestamp('onec_acked_at')->nullable();
            $table->timestamps();
            $table->unique('onec_guid');
            $table->index('reason');
            $table->index('status');
            $table->unique('number');
            $table->unique('uuid');
            $table->index(['warehouse_id', 'status']);
            $table->index('goods_receipt_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_off_acts');
    }
};
