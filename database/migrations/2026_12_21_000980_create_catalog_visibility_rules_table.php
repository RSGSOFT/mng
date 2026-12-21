<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_visibility_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('mode', 10);
            $table->unsignedBigInteger('category_key')->virtualAs('coalesce(category_id, 0)');
            $table->unsignedBigInteger('item_key')->virtualAs('coalesce(item_id, 0)');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index('partner_id');
            $table->index('item_id');
            $table->index('category_id');
            $table->unique(['partner_id', 'category_key', 'item_key'], 'catalog_visibility_rules_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_visibility_rules');
    }
};
