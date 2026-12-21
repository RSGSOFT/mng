<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_link_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('link_id')->constrained('tender_invitation_links')->cascadeOnDelete();
            $table->string('event', 20);
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['link_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_link_events');
    }
};
