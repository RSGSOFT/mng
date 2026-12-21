<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The item's page on the company website, typed in this app (never sent by 1C, never overwritten
     * by the catalogue sync). Shown as a QR code on the price checker.
     */
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('web_url', 255)->nullable()->after('barcode');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('web_url');
        });
    }
};
