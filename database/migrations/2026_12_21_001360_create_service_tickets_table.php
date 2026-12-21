<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_tickets', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 30);
            $table->foreignId('partner_id')->constrained();
            $table->foreignId('customer_asset_id')->constrained();
            $table->string('status', 30)->default('new');
            $table->string('urgency', 20)->default('normal');
            $table->text('problem');
            $table->string('contact_name', 255)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('location', 255)->nullable();
            $table->string('source', 20)->default('portal');
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users');
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('respond_due_at')->nullable();
            $table->timestamp('repair_due_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->boolean('under_warranty')->default(false);
            $table->date('warranty_until')->nullable();
            $table->text('resolution')->nullable();
            $table->bigInteger('labor_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->text('replacement_note')->nullable();
            $table->text('reject_reason')->nullable();
            $table->string('onec_state', 20)->nullable();
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->string('onec_number', 40)->nullable();
            $table->timestamp('onec_acked_at')->nullable();
            $table->timestamps();
            $table->timestamp('queued_at')->nullable();
            $table->unsignedInteger('queue_rank')->nullable();
            $table->foreignId('queue_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->string('queue_need', 255)->nullable();
            $table->date('queue_eta')->nullable();
            $table->index(['status', 'queued_at']);
            $table->unique('uuid');
            $table->index('partner_id');
            $table->unique('number');
            $table->index('customer_asset_id');
            $table->index('assigned_to');
            $table->unique('onec_guid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_tickets');
    }
};
