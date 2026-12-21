<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            SchemaColumns::ascii($table->string('barcode', 64));
            $table->timestamps();
            $table->unique(['item_id', 'barcode']);
            $table->index('barcode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_barcodes');
    }
};
