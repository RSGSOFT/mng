<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counterparty_id')->constrained('counterparties')->restrictOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->string('status', 16)->default('invited');
            $table->string('channel_preference', 10)->default('employee');
            $table->string('contact_email', 255)->nullable();
            $table->string('notice_locale', 5)->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->text('decline_reason')->nullable();
            $table->boolean('needs_addendum_confirmation')->default(false);
            $table->timestamps();
            $table->index('counterparty_id');
            $table->unique(['tender_id', 'counterparty_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_invitations');
    }
};
