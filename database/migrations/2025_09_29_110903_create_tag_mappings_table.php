<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('main_tag', 50);
            $table->string('keyword', 50);
            $table->timestamps();

            $table->unique(['main_tag', 'keyword']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_mappings');
    }
};
