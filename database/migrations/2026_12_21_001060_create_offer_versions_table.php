<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            $table->foreignId('root_offer_id')->constrained('offers')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->char('content_hash', 64);
            $table->json('payload');
            $table->timestamp('sent_at')->useCurrent();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20)->nullable();
            $table->string('document_locale', 5)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('root_offer_id');
            $table->unique('offer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_versions');
    }
};
