<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_bid_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_lot_id')->constrained('tender_bid_lots')->cascadeOnDelete();
            $table->foreignId('tender_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('charge_code', 30)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('basis', 20)->nullable();
            $table->decimal('quantity', 15, 3)->default(1);
            $table->bigInteger('unit_price_minor')->nullable();
            $table->bigInteger('amount_minor')->default(0);
            $table->string('inclusion', 14)->default('included');
            $table->bigInteger('estimate_minor')->nullable();
            $table->foreignId('estimate_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('offered_brand', 120)->nullable();
            $table->string('offered_model', 120)->nullable();
            $table->boolean('compliant')->default(true);
            $table->text('deviation')->nullable();
            $table->timestamps();
            $table->index('tender_item_id');
            $table->index('bid_lot_id');
        });

        SchemaChecks::add('tender_bid_lines', [
            'tender_bid_lines_amount_chk' => '((`amount_minor` >= 0) and ((`estimate_minor` is null) or (`estimate_minor` >= 0)))',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_bid_lines');
    }
};
