<?php

use App\Support\ReferenceSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_places', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('code', 80);
            $table->foreignId('parent_id')->nullable()->constrained('geo_places')->nullOnDelete();
            $table->char('country', 2)->default('UZ');
            $table->json('names');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('code');
            $table->index(['kind', 'parent_id']);
        });

        // Fills reference_items (created before) and geo_places; safe to repeat.
        ReferenceSeed::install();
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_places');
    }
};
