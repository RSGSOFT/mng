<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_snapshots', function (Blueprint $table) {
            SchemaColumns::ascii($table->char('id', 36));
            $table->string('endpoint', 20);
            $table->json('scope')->nullable();
            $table->unsignedSmallInteger('total_parts');
            $table->json('parts_processed')->nullable();
            $table->string('status', 15);
            $table->json('result')->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->primary('id');
            $table->index('finalized_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_snapshots');
    }
};
