<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_addenda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('summary', 255);
            $table->text('changes')->nullable();
            $table->timestamp('previous_bids_due_at')->nullable();
            $table->timestamp('new_bids_due_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['tender_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_addenda');
    }
};
