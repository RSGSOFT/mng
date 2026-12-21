<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_assets', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('partner_id')->constrained();
            $table->foreignId('item_serial_id')->nullable()->constrained();
            $table->foreignId('item_id')->nullable()->constrained();
            $table->string('model_name', 255)->nullable();
            $table->string('serial_raw', 100);
            $table->string('serial_normalized', 64);
            $table->string('source', 30);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->string('status', 30)->default('in_use');
            $table->string('location', 255)->nullable();
            $table->date('purchased_on')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained();
            $table->foreignId('delivery_id')->nullable()->constrained('deliveries');
            $table->date('warranty_until')->nullable();
            $table->timestamp('warranty_reminded_at')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['partner_id', 'status']);
            $table->index('warranty_until');
            $table->index('delivery_id');
            $table->index('order_id');
            $table->index('serial_normalized');
            $table->index('item_id');
            $table->unique('item_serial_id');
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_assets');
    }
};
