<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_invitation_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_invitation_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sent_via', 10)->nullable();
            $table->string('sent_to', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->unsignedSmallInteger('distinct_ip_count')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique('token_hash');
            $table->index(['tender_invitation_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_invitation_links');
    }
};
