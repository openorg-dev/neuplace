<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retires the tag_mappings table now that tagging uses the closed list in config/tagging.php.
 *
 * down() recreates the table empty since the legacy mapping seed data was removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tag_mappings');
    }

    public function down(): void
    {
        Schema::create('tag_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('main_tag', 50);
            $table->string('keyword', 50);
            $table->timestamps();

            $table->unique(['main_tag', 'keyword']);
        });
    }
};
