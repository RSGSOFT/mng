<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->string('type', 12);
            $table->string('status', 24);
            $table->string('method', 16)->default('rfq');
            $table->string('kind', 16)->default('spot');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notice_locale', 5)->default('ru');
            $table->char('evaluation_currency', 3)->default('UZS');
            $table->json('accepted_currencies');
            $table->json('fx_rates')->nullable();
            $table->foreignId('fx_set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fx_set_at')->nullable();
            $table->bigInteger('budget_minor')->nullable();
            $table->char('budget_currency', 3)->nullable();
            $table->foreignId('incumbent_counterparty_id')->nullable()->constrained('counterparties')->nullOnDelete();
            $table->boolean('incumbent_disclosed')->default(false);
            $table->bigInteger('incumbent_rate_minor')->nullable();
            $table->text('payment_terms')->nullable();
            $table->unsignedSmallInteger('payment_days')->nullable();
            $table->unsignedSmallInteger('prepayment_bp')->nullable();
            $table->unsignedSmallInteger('bid_validity_days')->default(30);
            $table->boolean('confidential')->default(true);
            $table->boolean('link_verification_required')->default(true);
            $table->boolean('urgent')->default(false);
            $table->text('urgent_justification')->nullable();
            $table->text('single_source_justification')->nullable();
            $table->string('incoterm', 3)->nullable();
            $table->string('incoterm_place', 255)->nullable();
            $table->foreignId('delivery_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->text('delivery_address')->nullable();
            $table->boolean('partial_deliveries_allowed')->nullable();
            $table->boolean('is_import')->default(false);
            $table->text('required_certificates')->nullable();
            $table->text('warranty_terms')->nullable();
            $table->decimal('expected_downtime_days', 5, 2)->default(1);
            $table->date('lane_period_from')->nullable();
            $table->date('lane_period_to')->nullable();
            $table->unsignedSmallInteger('shipments_per_month')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('clarification_deadline_at')->nullable();
            $table->timestamp('bids_due_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('awarded_at')->nullable();
            $table->timestamp('contracted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->unsignedSmallInteger('round')->default(1);
            $table->foreignId('parent_tender_id')->nullable()->constrained('tenders')->nullOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->json('completeness')->nullable();
            $table->json('acknowledged_warnings')->nullable();
            $table->string('decision_level', 10)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('requested_by');
            $table->index('department_id');
            $table->index('parent_tender_id');
            $table->index('bids_due_at');
            $table->unique('number');
            $table->unique('uuid');
            $table->index('owner_id');
            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenders');
    }
};
