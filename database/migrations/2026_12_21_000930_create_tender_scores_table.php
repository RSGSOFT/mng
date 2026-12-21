<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_lot_id')->constrained('tender_bid_lots')->cascadeOnDelete();
            $table->foreignId('criterion_id')->constrained('tender_criteria')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('score', 4, 2);
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->index('criterion_id');
            $table->unique(['bid_lot_id', 'criterion_id', 'user_id']);
        });

        SchemaChecks::add('tender_scores', [
            'tender_scores_range_chk' => '((`score` >= 0) and (`score` <= 10))',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_scores');
    }
};
