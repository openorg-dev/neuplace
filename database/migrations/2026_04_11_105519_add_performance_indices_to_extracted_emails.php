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
        Schema::table('extracted_emails', function (Blueprint $table) {
            // Speed up date-range filtering within sources
            $table->index(['user_id', 'source_id', 'sent_at'], 'idx_user_source_sent');

            // Speed up global date-range filtering (Used in EmailMetricsAggregator)
            $table->index('sent_at', 'idx_emails_sent_at');

            // Speed up navigation/unread resolution
            $table->index(['user_id', 'source_id', 'read_at'], 'idx_user_source_read');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropIndex('idx_user_source_sent');
            $table->dropIndex('idx_emails_sent_at');
            $table->dropIndex('idx_user_source_read');
        });
    }
};
