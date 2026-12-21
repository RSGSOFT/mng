<?php

use App\Support\SchemaChecks;
use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 64);
            $table->string('article', 64)->nullable();
            $table->string('barcode', 64)->nullable();
            // The item's page on the company website, typed in this app: never sent by 1C, never overwritten
            // by the sync. Shown as a QR code on the price checker.
            $table->string('web_url', 255)->nullable();
            $table->string('accountant_code', 64)->nullable();
            $table->string('class_code', 32)->nullable();
            $table->string('package_code', 32)->nullable();
            $table->string('hs_code', 10)->nullable();
            $table->decimal('gross_weight_kg', 12, 4)->nullable();
            $table->decimal('net_weight_kg', 12, 4)->nullable();
            $table->decimal('volume_m3', 12, 6)->nullable();
            $table->char('country_of_origin', 2)->nullable();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->string('type', 20);
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('tax_rate_bp');
            $table->boolean('is_vat_exempt')->default(false);
            $table->boolean('is_serialized')->default(false);
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->unsignedBigInteger('sale_price_minor')->nullable();
            $table->char('sale_currency', 3)->nullable();
            $table->unsignedBigInteger('purchase_price_minor')->nullable();
            $table->char('purchase_currency', 3)->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->decimal('min_order_qty', 15, 3)->nullable();
            $table->decimal('order_step', 15, 3)->nullable();
            $table->boolean('is_active')->default(true);
            SchemaColumns::ascii($table->char('external_id', 36));
            $table->string('external_code', 50)->nullable();
            $table->string('external_version', 64)->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->char('external_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('external_deleted_at')->nullable();
            SchemaColumns::ascii($table->char('last_seen_snapshot_id', 36)->nullable());
            $table->timestamps();
            $table->softDeletes();
            $table->boolean('portal_visible')->default(true);
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason', 60)->nullable();
            $table->index('needs_review');
            $table->index('category_id');
            $table->index('unit_id');
            $table->index('hs_code');
            $table->index('is_serialized');
            $table->index('package_code');
            $table->index('class_code');
            $table->index('accountant_code');
            $table->index('sku');
            $table->index('last_seen_snapshot_id');
            $table->index('external_code');
            $table->unique('external_id');
            $table->index('is_active');
            $table->index('name');
            $table->index('article');
            $table->index('barcode');
            $table->index(['is_active', 'category_id']);
        });

        SchemaChecks::add('items', [
            'items_moq_chk' => '((`min_order_qty` is null) or (`min_order_qty` > 0))',
            'items_purchase_currency_chk' => '((`purchase_price_minor` is null) or (`purchase_currency` is not null))',
            'items_sale_currency_chk' => '((`sale_price_minor` is null) or (`sale_currency` is not null))',
            'items_step_chk' => '((`order_step` is null) or (`order_step` > 0))',
            'items_tax_bp_chk' => '(`tax_rate_bp` <= 10000)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
