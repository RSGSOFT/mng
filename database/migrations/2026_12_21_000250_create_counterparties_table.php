<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counterparties', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('name', 255);
            $table->string('legal_name', 255)->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('city', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('website', 255)->nullable();
            $table->boolean('is_supplier')->default(false);
            $table->boolean('is_carrier')->default(false);
            $table->string('status', 24)->default('prospect');
            $table->text('status_reason')->nullable();
            $table->decimal('rating', 4, 2)->nullable();
            $table->unsignedInteger('fleet_size')->nullable();
            $table->json('vehicle_types')->nullable();
            $table->json('lanes')->nullable();
            $table->boolean('has_tir')->default(false);
            $table->boolean('has_adr')->default(false);
            $table->string('preferred_locale', 5)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('qualified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('qualified_at')->nullable();
            $table->text('notes')->nullable();
            SchemaColumns::ascii($table->char('external_id', 36)->nullable());
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('partner_id')->nullable()->constrained();
            $table->foreignId('supplier_category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->unique('uuid');
            $table->index('tax_id');
            $table->index('partner_id');
            $table->index('owner_id');
            $table->index('name');
            $table->index(['is_supplier', 'status']);
            $table->index(['is_carrier', 'status']);
            $table->unique('external_id');
            $table->index('department_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counterparties');
    }
};
