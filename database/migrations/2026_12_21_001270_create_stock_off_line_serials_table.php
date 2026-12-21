<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_off_line_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained('stock_off_lines')->restrictOnDelete();
            $table->foreignId('item_serial_id')->constrained()->restrictOnDelete();
            $table->string('serial_number', 64);
            $table->string('active_key', 40)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique('active_key');
            $table->index('item_serial_id');
            $table->unique(['line_id', 'item_serial_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_off_line_serials');
    }
};
