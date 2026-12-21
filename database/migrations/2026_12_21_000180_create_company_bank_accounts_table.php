<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_name', 255);
            $table->string('mfo', 5);
            $table->string('account_number', 20);
            $table->char('currency', 3);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            SchemaColumns::ascii($table->char('onec_guid', 36)->nullable());
            $table->timestamps();
            $table->unique('onec_guid');
            $table->index(['currency', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_bank_accounts');
    }
};
