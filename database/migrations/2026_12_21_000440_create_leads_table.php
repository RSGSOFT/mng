<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->string('number', 20);
            $table->string('status', 20);
            $table->string('source', 20);
            $table->string('campaign', 120)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('partners')->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company_name', 255)->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->string('industry', 120)->nullable();
            $table->string('contact_name', 255)->nullable();
            $table->string('contact_position', 120)->nullable();
            $table->string('contact_email', 255)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->text('need')->nullable();
            $table->unsignedBigInteger('est_value_minor')->nullable();
            $table->char('currency', 3);
            $table->date('expected_close_date')->nullable();
            $table->boolean('budget_confirmed')->default(false);
            $table->boolean('authority_confirmed')->default(false);
            $table->boolean('need_confirmed')->default(false);
            $table->boolean('timeline_confirmed')->default(false);
            $table->string('close_reason', 40)->nullable();
            $table->text('close_note')->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('conversion_kind', 20)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('anonymised_at')->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->bigInteger('telegram_user_id')->nullable();
            $table->string('telegram_username', 64)->nullable();
            $table->string('locale', 5)->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('sale_type', 10)->nullable();
            $table->unsignedTinyInteger('score')->default(0);
            $table->text('duplicate_override_reason')->nullable();
            $table->index(['status', 'converted_at']);
            $table->index(['status', 'closed_at']);
            $table->unique('uuid');
            $table->index('telegram_chat_id');
            $table->index('tax_id');
            $table->index(['status', 'last_activity_at']);
            $table->index(['owner_id', 'status']);
            $table->unique('number');
            $table->index('customer_id');
            $table->index('contact_phone');
            $table->index('contact_id');
            $table->index('contact_email');
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => Schema::dropIfExists('leads'));
    }
};
