<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // partners and leads point to each other, so partners is created before leads exists.
        Schema::withoutForeignKeyConstraints(function (): void {
            Schema::create('partners', function (Blueprint $table) {
                $table->id();
                $table->char('uuid', 36);
                $table->string('origin', 10)->default('crm');
                $table->string('name', 255);
                $table->string('name_normalized', 255);
                $table->string('legal_name', 255)->nullable();
                $table->string('legal_type', 20)->default('legal_entity');
                $table->string('tax_id', 32)->nullable();
                $table->char('country', 2)->default('UZ');
                $table->string('city', 120)->nullable();
                $table->text('address')->nullable();
                $table->string('postal_code', 20)->nullable();
                $table->string('phone', 32)->nullable();
                $table->string('email', 255)->nullable();
                $table->string('website', 255)->nullable();
                $table->string('industry', 120)->nullable();
                $table->char('currency', 3);
                $table->unsignedSmallInteger('payment_terms_days')->nullable();
                $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
                $table->string('preferred_locale', 5)->nullable();
                $table->boolean('portal_enabled')->default(false);
                $table->bigInteger('portal_approval_threshold_minor')->nullable();
                $table->text('notes')->nullable();
                $table->string('sync_status', 15)->default('not_synced');
                $table->timestamp('sync_queued_at')->nullable();
                $table->string('sync_error', 255)->nullable();
                $table->json('sync_error_fields')->nullable();
                $table->unsignedSmallInteger('sync_attempts')->default(0);
                SchemaColumns::ascii($table->char('merged_into_external_id', 36)->nullable());
                $table->boolean('has_duplicate_tax_id')->default(false);
                SchemaColumns::ascii($table->char('external_id', 36)->nullable());
                $table->string('external_code', 50)->nullable();
                $table->string('external_version', 64)->nullable();
                $table->timestamp('external_updated_at')->nullable();
                $table->char('external_hash', 64)->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->timestamp('external_deleted_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->string('crm_tax_key', 32)->nullable()->virtualAs('case when origin = \'crm\' and deleted_at is null and tax_id is not null then tax_id end');
                $table->string('vat_registration_code', 20)->nullable();
                $table->string('oked', 10)->nullable();
                $table->string('signatory_name', 255)->nullable();
                $table->string('signatory_position', 255)->nullable();
                $table->string('signatory_basis', 255)->nullable();
                $table->unsignedBigInteger('credit_limit_minor')->nullable();
                $table->char('credit_limit_currency', 3)->nullable();
                $table->boolean('manual_hold')->default(false);
                $table->string('manual_hold_reason', 255)->nullable();
                $table->string('sale_type', 10)->default('b2b');
                $table->boolean('is_customer')->default(true);
                $table->boolean('is_supplier')->default(false);
                $table->boolean('is_carrier')->default(false);
                $table->string('acquisition_source', 20)->nullable();
                $table->string('acquisition_campaign', 120)->nullable();
                $table->foreignId('source_lead_id')->nullable()->constrained('leads')->nullOnDelete();
                $table->boolean('telegram_service_updates')->default(true);
                $table->boolean('sync_with_1c')->default(false);
                $table->foreignId('industry_id')->nullable()->constrained('reference_items')->nullOnDelete();
                $table->foreignId('region_id')->nullable()->constrained('geo_places')->nullOnDelete();
                $table->foreignId('city_id')->nullable()->constrained('geo_places')->nullOnDelete();
                $table->boolean('needs_review')->default(false);
                $table->string('review_reason', 60)->nullable();
                $table->index('needs_review');
                $table->unique('uuid');
                $table->index('tax_id');
                $table->index('sync_status');
                $table->index('source_lead_id');
                $table->index('phone');
                $table->index(['owner_id', 'name'], 'partners_owner_name_index');
                $table->index('name_normalized');
                $table->index('is_supplier');
                $table->index('is_customer');
                $table->index('is_carrier');
                $table->unique('external_id');
                $table->index('external_code');
                $table->index('email');
                $table->unique('crm_tax_key', 'partners_crm_tax_unique');
            });
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => Schema::dropIfExists('partners'));
    }
};
