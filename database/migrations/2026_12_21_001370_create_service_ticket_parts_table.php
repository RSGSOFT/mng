<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_ticket_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained();
            $table->string('description', 255);
            $table->decimal('quantity', 15, 3);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index('item_id');
            $table->index('service_ticket_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_ticket_parts');
    }
};
