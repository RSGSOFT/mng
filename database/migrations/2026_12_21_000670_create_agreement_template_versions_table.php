<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('agreement_templates')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('locale', 5);
            $table->longText('body');
            $table->json('variables')->nullable();
            $table->json('clauses')->nullable();
            // Agreement constructor: ordered block codes; not null = block-based version (body unused).
            $table->json('blocks')->nullable();
            $table->string('status', 10);
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->timestamps();
            $table->index(['template_id', 'locale', 'status']);
            $table->unique(['template_id', 'version', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_template_versions');
    }
};
