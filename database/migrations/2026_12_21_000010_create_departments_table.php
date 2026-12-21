<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->json('name')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index('parent_id');
            $table->unique('code');
        });

        $now = now();
        foreach (['sales', 'purchase', 'logistics', 'finance', 'management', 'it', 'support', 'warehouse', 'service'] as $order => $code) {
            DB::table('departments')->insert(['code' => $code, 'name' => null, 'is_active' => true, 'sort_order' => ($order + 1) * 10, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('departments')) {
            DB::table('departments')->update(['parent_id' => null]);
        }
        Schema::dropIfExists('departments');
    }
};
