<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('locale', 5);
            $table->longText('html');
            $table->char('sha256', 64);
            $table->timestamp('rendered_at')->useCurrent();
            $table->foreignId('rendered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['agreement_id', 'version', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_versions');
    }
};
