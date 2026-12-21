<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('serial_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            $table->string('serial_raw', 120)->nullable();
            $table->string('serial_normalized', 64)->nullable();
            $table->date('warranty_until')->nullable();
            $table->string('note', 255)->nullable();
            $table->string('result', 24);
            $table->string('message', 255)->nullable();
            $table->boolean('is_damaged')->default(false);
            $table->index(['batch_id', 'row_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_import_rows');
    }
};
