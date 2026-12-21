<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Agreement constructor: the block library. A block is a numbered section (heading and
        // numbered points) or a plain part (preamble, requisites); its text lives in variants per
        // language, one of them the default (enforced in ManageAgreementBlocks).
        Schema::create('agreement_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('kind', 10);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_blocks');
    }
};
