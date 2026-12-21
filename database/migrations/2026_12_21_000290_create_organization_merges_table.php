<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('partners');
            $table->foreignId('counterparty_id')->constrained('counterparties');
            $table->string('action', 20);
            $table->string('tax_id', 32)->nullable();
            $table->json('conflicts')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('counterparty_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_merges');
    }
};
