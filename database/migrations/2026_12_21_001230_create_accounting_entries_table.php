<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_entries', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('entry_type', 24);
            $table->foreignId('customer_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('allocation_id')->nullable()->constrained('payment_allocations')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('occurred_on');
            $table->char('period', 7);
            $table->string('source', 8);
            $table->foreignId('causer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reverses_entry_id')->nullable()->constrained('accounting_entries')->restrictOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('reverses_entry_id');
            $table->index('allocation_id');
            $table->index('invoice_id');
            $table->unique('uuid');
            $table->index('period');
            $table->index('payment_id');
            $table->index('order_id');
            $table->index(['customer_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('accounting_entries')) {
            DB::table('accounting_entries')->update(['reverses_entry_id' => null]);
        }
        Schema::dropIfExists('accounting_entries');
    }
};
