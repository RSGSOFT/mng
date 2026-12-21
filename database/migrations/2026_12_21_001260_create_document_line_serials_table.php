<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_line_serials', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 24);
            $table->unsignedBigInteger('document_id');
            $table->string('line_type', 24);
            $table->unsignedBigInteger('line_id');
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_serial_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('serial_number', 64);
            $table->string('serial_raw', 100);
            $table->string('status', 10);
            $table->foreignId('replaced_by_id')->nullable()->constrained('document_line_serials')->nullOnDelete();
            $table->string('active_key', 150)->nullable();
            $table->unsignedInteger('position')->default(1);
            $table->unsignedBigInteger('import_batch_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->boolean('is_damaged')->default(false);
            $table->string('damage_note', 250)->nullable();
            $table->index('item_id');
            $table->index('item_serial_id');
            $table->unique('active_key');
            $table->index(['document_type', 'document_id']);
            $table->index(['line_type', 'line_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_line_serials');
    }
};
