<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_bid_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_id')->constrained('tender_bids')->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained('tender_lots')->restrictOnDelete();
            $table->unsignedTinyInteger('variant_no')->default(1);
            $table->string('variant_label', 255)->nullable();
            $table->bigInteger('total_minor')->default(0);
            $table->unsignedSmallInteger('transit_days')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->string('route', 255)->nullable();
            $table->string('border_crossing', 120)->nullable();
            $table->string('vehicle_offered', 120)->nullable();
            $table->bigInteger('downtime_rate_minor_per_day')->nullable();
            $table->string('payment_terms_offered', 255)->nullable();
            $table->text('exceptions')->nullable();
            $table->bigInteger('landed_cost_minor')->nullable();
            $table->boolean('uses_estimates')->default(false);
            $table->decimal('score', 6, 3)->nullable();
            $table->unsignedSmallInteger('rank')->nullable();
            $table->json('knockout_reasons')->nullable();
            $table->json('breakdown')->nullable();
            $table->timestamps();
            $table->index('lot_id');
            $table->unique(['bid_id', 'lot_id', 'variant_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_bid_lots');
    }
};
