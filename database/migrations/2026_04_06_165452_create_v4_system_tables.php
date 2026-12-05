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
        if (! Schema::hasTable('dismissed_updates')) {
            Schema::create('dismissed_updates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->onDelete('cascade');
                $table->unsignedBigInteger('update_id');
                $table->timestamps();

                $table->unique(['user_id', 'update_id']);

                $table->foreign('update_id')->references('id')->on('extracted_emails')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('source_preferences')) {
            Schema::create('source_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->onDelete('cascade');
                $table->foreignId('source_id')->constrained()->onDelete('cascade');
                $table->decimal('weight', 10, 2)->default(1.0);
                $table->timestamps();

                $table->unique(['user_id', 'source_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('v4_system_tables');
    }
};
