<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_bid_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_id')->constrained('tender_bids')->cascadeOnDelete();
            $table->string('received_via', 12);
            $table->timestamp('received_at')->useCurrent();
            $table->string('sender_name', 255);
            $table->string('sender_contact', 255)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique('bid_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_bid_sources');
    }
};
