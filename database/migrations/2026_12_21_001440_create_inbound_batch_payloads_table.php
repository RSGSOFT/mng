<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_batch_payloads', function (Blueprint $table) {
            $table->foreignId('inbound_batch_id')->constrained('inbound_batches')->cascadeOnDelete();
            $table->longText('payload');
            $table->timestamp('created_at')->useCurrent();
            $table->primary('inbound_batch_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_batch_payloads');
    }
};
