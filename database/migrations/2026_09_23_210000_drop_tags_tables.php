<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retires the free-text tag tables now that topic and purpose live on sources.
 *
 * Keep the migrations that create these tables: an earlier migration
 * (2026_05_08_070541_add_intelligence_columns_to_extracted_emails_table)
 * writes to source_tag, so fresh databases must create, use, and then drop them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('source_tag');
        Schema::dropIfExists('tags');
    }

    public function down(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('source_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['source_id', 'tag_id']);
        });
    }
};
