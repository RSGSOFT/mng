<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('status', 12);
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('planned_on')->nullable();
            $table->date('delivered_on')->nullable();
            $table->unsignedBigInteger('shipment_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->string('onec_number', 30)->nullable();
            $table->string('onec_state', 16)->default('not_sent');
            $table->timestamp('onec_acked_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->timestamp('packed_at')->nullable();
            $table->foreignId('packed_by')->nullable()->constrained('users')->nullOnDelete();
            // Spec 06 section 31: self pick-up handover (who collected, their document).
            $table->string('pickup_person', 160)->nullable();
            $table->string('pickup_document', 60)->nullable();
            $table->index('warehouse_id');
            $table->unique('uuid');
            $table->index('status');
            $table->index(['order_id', 'status']);
            $table->unique('onec_guid');
            $table->unique('number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
