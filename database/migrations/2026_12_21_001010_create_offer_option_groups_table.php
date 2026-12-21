<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->char('stable_key', 36);
            $table->unsignedSmallInteger('position');
            $table->string('kind', 12);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('min_select');
            $table->unsignedTinyInteger('max_select');
            $table->timestamps();
            $table->unique(['offer_id', 'stable_key']);
            $table->index(['offer_id', 'position']);
        });

        SchemaChecks::add('offer_option_groups', [
            'offer_groups_max_chk' => '(`max_select` >= 1)',
            'offer_groups_min_max_chk' => '(`min_select` <= `max_select`)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_option_groups');
    }
};
