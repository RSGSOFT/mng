<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('type', 12);
            $table->string('status', 10);
            $table->string('source', 16);
            $table->string('number', 40);
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('partners')->restrictOnDelete();
            $table->foreignId('agreement_id')->nullable()->constrained()->nullOnDelete();
            $table->char('currency', 3);
            $table->boolean('prices_include_vat')->default(false);
            $table->unsignedBigInteger('net_minor');
            $table->unsignedBigInteger('vat_minor');
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('requested_amount_minor')->nullable();
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->foreignId('bank_account_id')->nullable()->constrained('company_bank_accounts')->nullOnDelete();
            $table->string('document_locale', 5)->nullable();
            $table->string('esf_id', 64)->nullable();
            $table->string('esf_status', 16)->nullable();
            $table->string('external_ref', 40)->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained()->nullOnDelete();
            $table->char('period', 7);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('void_requested_at')->nullable();
            $table->foreignId('void_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('void_approved_by')->nullable()->constrained('users')->nullOnDelete();
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->string('onec_state', 16)->default('not_sent');
            $table->json('code_warnings')->nullable();
            $table->timestamps();
            $table->index('agreement_id');
            $table->unique('onec_guid');
            $table->unique('uuid');
            $table->index('period');
            $table->index(['type', 'issued_on']);
            $table->index(['customer_id', 'status']);
            $table->index('order_id');
            $table->unique(['type', 'number', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
