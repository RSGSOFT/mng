<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kb_articles', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->char('locale', 2);
            $table->foreignId('translation_of_id')->nullable()->constrained('kb_articles')->nullOnDelete();
            $table->string('audience', 20)->default('customer');
            $table->string('status', 20)->default('draft');
            $table->string('title', 255);
            $table->text('body');
            $table->text('keywords')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'audience', 'locale']);
            $table->index(['kind', 'status']);
            $table->index('item_id');
            $table->index('category_id');

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['title', 'body', 'keywords'], 'kb_articles_search_fulltext');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kb_articles');
    }
};
