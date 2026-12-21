<?php

use App\Support\SchemaColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 120);
            $table->string('last_name', 120)->nullable();
            $table->string('position', 120)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 32)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->text('notes')->nullable();
            SchemaColumns::ascii($table->char('external_id', 36)->nullable());
            $table->string('external_code', 50)->nullable();
            $table->string('external_version', 64)->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->char('external_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('external_deleted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->boolean('is_billing_contact')->default(false);
            $table->boolean('is_signatory')->default(false);
            $table->string('telegram_username', 64)->nullable();
            $table->string('preferred_locale', 5)->nullable();
            $table->unsignedBigInteger('legacy_counterparty_contact_id')->nullable();
            $table->timestamp('portal_invite_requested_at')->nullable();
            $table->foreignId('portal_invite_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('primary_key')->nullable()->virtualAs('case when is_primary = 1 and deleted_at is null then partner_id end');
            $table->index(['partner_id', 'is_primary']);
            $table->unique('uuid');
            $table->index('phone');
            $table->unique('primary_key', 'contacts_one_primary_unique');
            $table->unique('legacy_counterparty_contact_id');
            $table->unique('external_id');
            $table->index('external_code');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
