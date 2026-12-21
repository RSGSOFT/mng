<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fx_rates', function (Blueprint $table) {
            $table->id();
            $table->char('currency', 3);
            $table->date('rate_date');
            $table->decimal('rate', 18, 8);
            $table->string('source', 12)->default('cbu_manual');
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['currency', 'rate_date']);
        });

        SchemaChecks::add('fx_rates', [
            'fx_rates_rate_chk' => '(`rate` > 0)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_rates');
    }
};
