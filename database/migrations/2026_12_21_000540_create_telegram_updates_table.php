<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_updates', function (Blueprint $table) {
            $table->unsignedBigInteger('update_id');
            $table->timestamp('received_at')->useCurrent();
            $table->primary('update_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_updates');
    }
};
