<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {

            $table->enum('status_meta', ['pending', 'processing', 'success', 'failed'])->default('pending');
            $table->timestamp('last_processed_meta_at')->nullable();

            $table->enum('status_tagging', ['pending', 'processing', 'success', 'failed'])->default('pending');
            $table->timestamp('last_processed_tagging_at')->nullable();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            //
        });
    }
};
