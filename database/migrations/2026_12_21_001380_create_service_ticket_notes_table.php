<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->text('body');
            $table->boolean('is_internal')->default(true);
            $table->timestamp('created_at')->nullable();
            $table->index('service_ticket_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_ticket_notes');
    }
};
