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
        Schema::create('source_feedback_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_id')
                ->constrained('source_feedbacks')
                ->onDelete('cascade');

            $table->foreignId('source_id')
                ->constrained()
                ->onDelete('cascade');

            $table->string('corrected_domain')->nullable();
            $table->json('corrected_tags')->nullable();

            $table->text('ai_notes')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('source_feedback_results');
    }
};
