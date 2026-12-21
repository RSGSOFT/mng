<?php

use App\Support\SchemaChecks;
use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('reserved', 15, 3)->default(0);
            $table->bigInteger('cost_minor')->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->timestamp('as_of')->useCurrent();
            $table->timestamp('received_at')->useCurrent();
            SchemaColumns::ascii($table->char('last_seen_snapshot_id', 36)->nullable());
            $table->timestamps();
            $table->index(['warehouse_id', 'last_seen_snapshot_id'], 'item_stocks_wh_seen_index');
            $table->unique(['item_id', 'warehouse_id']);
        });

        SchemaChecks::add('item_stocks', [
            'item_stocks_reserved_chk' => '(`reserved` >= 0)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('item_stocks');
    }
};
