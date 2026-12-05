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
        // Drop existing table to implement the new clean schema (Non-production strategy)
        Schema::dropIfExists('user_notifications');

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Domain-based event type (format: domain.event, e.g., sync.completed)
            $table->string('type', 100);

            // Notification message (HTML or plain text)
            $table->text('message')->nullable();

            // Metadata for dynamic content or UI rendering
            $table->json('meta')->nullable();

            // Action buttons configuration
            $table->string('action_text')->nullable();
            $table->string('action_url')->nullable(); // Route name or full URL
            $table->json('action_params')->nullable(); // Params for route()

            // UI configuration
            $table->boolean('is_dismissible')->default(true);

            // Deduplication key to prevent repeated notifications
            $table->string('dedup_key')->nullable();

            // Virtual column for unique constraint (only one unread per dedup_key)
            // MySQL 8.0 support confirmed
            $table->boolean('is_unread')->virtualAs('read_at IS NULL');

            // Lifespan and tracking
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('seen_at')->nullable(); // When the user viewed the notification center
            $table->timestamp('read_at')->nullable(); // When the user dismissed/clicked the notification

            $table->timestamps();

            // Performance and integrity indexes
            $table->index(['user_id', 'expires_at']);
            $table->index(['user_id', 'seen_at']);
            $table->index(['user_id', 'type']);

            // Unique constraint: only one unread notification per user+type+dedup_key
            $table->unique(['user_id', 'dedup_key', 'is_unread'], 'user_notifications_dedup_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
