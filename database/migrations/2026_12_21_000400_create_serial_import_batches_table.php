<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_import_batches', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('context_type', 24);
            $table->unsignedBigInteger('context_id');
            $table->string('file_name', 255);
            $table->char('file_hash', 64);
            $table->string('disk_path', 255)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->string('format', 8);
            $table->string('encoding_detected', 20)->nullable();
            $table->string('delimiter_detected', 4)->nullable();
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_ok')->default(0);
            $table->unsignedInteger('rows_warning')->default(0);
            $table->unsignedInteger('rows_error')->default(0);
            $table->string('mode', 16)->default('all_or_nothing');
            $table->string('status', 12);
            $table->string('committed_key', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('committed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique('committed_key');
            $table->unique('uuid');
            $table->index(['context_type', 'context_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_import_batches');
    }
};
