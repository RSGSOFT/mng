<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->string('source', 14)->default('tender_award');
            $table->foreignId('tender_award_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('counterparties')->restrictOnDelete();
            $table->string('supplier_order_ref', 60)->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->char('currency', 3);
            $table->bigInteger('subtotal_minor')->default(0);
            $table->string('incoterm', 3)->nullable();
            $table->string('incoterm_place', 255)->nullable();
            $table->char('pickup_country', 2)->nullable();
            $table->string('pickup_city', 120)->nullable();
            $table->text('pickup_address')->nullable();
            $table->foreignId('destination_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->date('readiness_date')->nullable();
            $table->date('required_delivery_date')->nullable();
            $table->text('payment_terms')->nullable();
            $table->json('documents_available')->nullable();
            $table->text('special_handling')->nullable();
            $table->unsignedSmallInteger('payment_days')->nullable();
            $table->unsignedSmallInteger('prepayment_bp')->nullable();
            $table->string('onec_number', 30)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
            $table->index('department_id');
            $table->index('owner_id');
            $table->index('order_id');
            $table->index('readiness_date');
            $table->unique('tender_award_id');
            $table->unique('number');
            $table->unique('uuid');
            $table->index('supplier_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
