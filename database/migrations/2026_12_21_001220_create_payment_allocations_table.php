<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->bigInteger('order_amount_minor');
            $table->decimal('fx_rate', 18, 8)->nullable();
            $table->date('fx_rate_date')->nullable();
            $table->string('fx_source', 12)->nullable();
            $table->foreignId('reverses_id')->nullable()->constrained('payment_allocations')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->char('period', 7);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index('invoice_id');
            $table->unique('reverses_id');
            $table->index('order_id');
            $table->index(['payment_id', 'order_id']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('payment_allocations')) {
            DB::table('payment_allocations')->update(['reverses_id' => null]);
        }
        Schema::dropIfExists('payment_allocations');
    }
};
