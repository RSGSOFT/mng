<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->string('status', 20);
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('counterparty_name', 255)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->unsignedBigInteger('return_of_delivery_id')->nullable();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('received_on');
            $table->string('supplier_doc_ref', 60)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->string('onec_number', 30)->nullable();
            $table->string('onec_state', 16)->default('not_sent');
            $table->timestamp('onec_acked_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->string('origin', 10)->default('crm');
            SchemaColumns::ascii($table->string('external_id', 36)->nullable());
            $table->string('external_number', 50)->nullable();
            $table->date('external_date')->nullable();
            $table->foreignId('supplier_partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->char('external_hash', 64)->nullable();
            $table->unsignedInteger('sync_version')->default(1);
            $table->timestamp('external_updated_at')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason', 60)->nullable();
            $table->index('warehouse_id');
            $table->unique('uuid');
            $table->index(['status', 'received_on']);
            $table->index('return_of_delivery_id');
            $table->index('origin');
            $table->unique('onec_guid');
            $table->unique('number');
            $table->index('needs_review');
            $table->unique('external_id');
            $table->index('customer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipts');
    }
};
