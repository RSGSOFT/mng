<?php

use App\Support\SchemaChecks;
use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->string('direction', 8);
            $table->string('kind', 10);
            $table->string('status', 16);
            $table->string('source', 8);
            $table->foreignId('customer_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('paid_on');
            $table->string('method', 16);
            $table->foreignId('company_bank_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payer_name', 255);
            $table->string('payer_tax_id', 32)->nullable();
            $table->string('payer_account', 34)->nullable();
            $table->string('reference_number', 64)->nullable();
            $table->text('purpose')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('refund_of_payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->foreignId('proof_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->unsignedBigInteger('allocated_minor')->default(0);
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->char('period', 7);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->foreignId('void_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('void_requested_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('match_state', 20)->nullable();
            $table->boolean('posted_in_locked_period')->default(false);
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->string('onec_number', 40)->nullable();
            $table->boolean('onec_posted')->nullable();
            $table->string('onec_version', 64)->nullable();
            $table->timestamp('onec_updated_at')->nullable();
            $table->timestamp('onec_acked_at')->nullable();
            $table->string('onec_error', 255)->nullable();
            $table->timestamps();
            $table->foreignId('planned_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unique('uuid');
            $table->index('status');
            $table->index(['source', 'status']);
            $table->index('refund_of_payment_id');
            $table->index('reference_number');
            $table->index('recorded_by');
            $table->index('period');
            $table->index('paid_on');
            $table->unique('onec_guid');
            $table->unique('number');
            $table->index(['customer_id', 'paid_on']);
        });

        SchemaChecks::add('payments', [
            'payments_allocated_chk' => '((`allocated_minor` + `refunded_minor`) <= `amount_minor`)',
            'payments_amount_chk' => '(`amount_minor` > 0)',
        ]);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('payments')) {
            DB::table('payments')->update(['refund_of_payment_id' => null]);
        }
        Schema::dropIfExists('payments');
    }
};
