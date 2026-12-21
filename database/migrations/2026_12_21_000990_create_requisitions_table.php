<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requisitions', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 30);
            $table->foreignId('partner_id')->constrained();
            $table->string('status', 20)->default('draft');
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('purchase_manager_id')->nullable()->constrained('users');
            $table->string('title', 255)->nullable();
            $table->string('delivery_location', 500)->nullable();
            $table->date('needed_by')->nullable();
            $table->text('notes')->nullable();
            $table->text('return_comment')->nullable();
            $table->text('reject_reason')->nullable();
            $table->text('decline_reason')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users');
            $table->foreignId('merged_into_id')->nullable()->constrained('requisitions');
            $table->foreignId('split_from_id')->nullable()->constrained('requisitions');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index('partner_id');
            $table->index('split_from_id');
            $table->index('merged_into_id');
            $table->index('owner_id');
            $table->index('requester_id');
            $table->index('status');
            $table->unique('number');
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requisitions');
    }
};
