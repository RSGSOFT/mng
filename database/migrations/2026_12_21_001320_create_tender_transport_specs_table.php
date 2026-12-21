<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_transport_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->constrained('tender_lots')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->char('origin_country', 2)->nullable();
            $table->string('origin_city', 120)->nullable();
            $table->text('origin_address')->nullable();
            $table->string('origin_postcode', 20)->nullable();
            $table->decimal('origin_lat', 9, 6)->nullable();
            $table->decimal('origin_lng', 9, 6)->nullable();
            $table->char('destination_country', 2)->nullable();
            $table->string('destination_city', 120)->nullable();
            $table->text('destination_address')->nullable();
            $table->string('destination_postcode', 20)->nullable();
            $table->decimal('destination_lat', 9, 6)->nullable();
            $table->decimal('destination_lng', 9, 6)->nullable();
            $table->string('border_crossing', 120)->nullable();
            $table->string('border_policy', 16)->nullable();
            $table->string('clearance_place', 160)->nullable();
            $table->json('avoid_countries')->nullable();
            $table->boolean('sanctions_reviewed')->default(false);
            $table->date('readiness_date')->nullable();
            $table->date('pickup_from')->nullable();
            $table->date('pickup_to')->nullable();
            $table->date('delivery_from')->nullable();
            $table->date('delivery_to')->nullable();
            $table->unsignedSmallInteger('max_transit_days')->nullable();
            $table->string('mode', 12)->nullable();
            $table->string('load_type', 12)->nullable();
            $table->string('vehicle_type', 80)->nullable();
            $table->unsignedSmallInteger('units_count')->default(1);
            $table->boolean('transshipment_allowed')->nullable();
            $table->boolean('partial_allowed')->nullable();
            $table->text('cargo_description')->nullable();
            $table->json('hs_codes')->nullable();
            $table->decimal('gross_kg', 12, 3)->nullable();
            $table->decimal('net_kg', 12, 3)->nullable();
            $table->decimal('volume_m3', 12, 3)->nullable();
            $table->unsignedInteger('packages_count')->nullable();
            $table->string('package_type', 30)->nullable();
            $table->unsignedInteger('pallets_count')->nullable();
            $table->string('pallet_type', 30)->nullable();
            $table->text('dimensions')->nullable();
            $table->boolean('stackable')->nullable();
            $table->bigInteger('cargo_value_minor')->nullable();
            $table->char('cargo_currency', 3)->nullable();
            $table->boolean('is_dangerous')->nullable();
            $table->string('un_number', 10)->nullable();
            $table->string('adr_class', 10)->nullable();
            $table->string('packing_group', 5)->nullable();
            $table->boolean('is_temperature_controlled')->nullable();
            $table->decimal('temp_min_c', 4, 1)->nullable();
            $table->decimal('temp_max_c', 4, 1)->nullable();
            $table->boolean('is_oversize')->nullable();
            $table->text('oversize_notes')->nullable();
            $table->text('special_handling')->nullable();
            $table->string('loading_method', 12)->nullable();
            $table->string('loading_equipment', 80)->nullable();
            $table->string('loaded_by', 16)->nullable();
            $table->string('unloading_method', 12)->nullable();
            $table->string('unloading_equipment', 80)->nullable();
            $table->string('unloaded_by', 16)->nullable();
            $table->unsignedSmallInteger('free_loading_hours')->nullable();
            $table->unsignedSmallInteger('free_customs_hours')->nullable();
            $table->unsignedSmallInteger('free_unloading_hours')->nullable();
            $table->string('container_owner', 3)->nullable();
            $table->unsignedSmallInteger('container_free_days')->nullable();
            $table->string('container_return_location', 160)->nullable();
            $table->string('incoterm', 3)->nullable();
            $table->string('incoterm_place', 255)->nullable();
            $table->string('export_clearance_by', 16)->nullable();
            $table->string('import_clearance_by', 16)->nullable();
            $table->string('importer_of_record', 160)->nullable();
            $table->json('charges_payer')->nullable();
            $table->string('insurance_by', 16)->nullable();
            $table->bigInteger('insured_value_minor')->nullable();
            $table->string('insurance_cover', 40)->nullable();
            $table->json('required_documents')->nullable();
            $table->json('driver_vehicle_documents')->nullable();
            $table->text('tracking_requirement')->nullable();
            $table->text('penalties')->nullable();
            $table->unsignedSmallInteger('late_penalty_bp_per_day')->nullable();
            $table->unsignedSmallInteger('penalty_cap_bp')->nullable();
            $table->text('fuel_adjustment')->nullable();
            $table->text('force_majeure')->nullable();
            $table->text('site_contacts')->nullable();
            $table->json('prefilled_from')->nullable();
            $table->timestamps();
            $table->index('purchase_order_id');
            $table->unique('lot_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_transport_specs');
    }
};
