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
        Schema::dropIfExists('recently_reads');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('recently_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('update_id')->constrained('extracted_emails')->onDelete('cascade');
            $table->timestamps();

            $table->unique(['user_id', 'update_id']);
        });
    }
};
