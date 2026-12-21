<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_comparisons', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('tender_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('round_no')->default(1);
            $table->unsignedSmallInteger('version');
            $table->string('status', 12);
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
            $table->unique('uuid');
            $table->unique(['tender_id', 'round_no', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_comparisons');
    }
};
