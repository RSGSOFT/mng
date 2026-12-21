<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Spec 06 section 6.4 / 7.4: order amendments after the order started (changes as a json diff).
        Schema::create('order_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 16);
            $table->json('changes');
            $table->string('reason', 500);
            $table->boolean('needs_approval')->default(false);
            $table->unsignedSmallInteger('required_discount_bp')->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->unsignedInteger('revision_from')->nullable();
            $table->unsignedInteger('revision_to')->nullable();
            $table->json('totals_before')->nullable();
            $table->json('totals_after')->nullable();
            $table->foreignId('addendum_agreement_id')->nullable()->constrained('agreements')->nullOnDelete();
            $table->timestamps();
            $table->unique(['order_id', 'number']);
            $table->index(['order_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_amendments');
    }
};
