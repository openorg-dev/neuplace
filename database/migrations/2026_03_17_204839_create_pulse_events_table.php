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
        Schema::create('pulse_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('insight_key');
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action_type')->nullable();

            $table->timestamp('shown_at');
            $table->timestamp('acted_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();

            $table->timestamps();

            // Indexes for performance (cooldown and analytics)
            $table->index(['user_id', 'insight_key']);
            $table->index(['user_id', 'source_id']);
            $table->index(['user_id', 'shown_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pulse_events');
    }
};
