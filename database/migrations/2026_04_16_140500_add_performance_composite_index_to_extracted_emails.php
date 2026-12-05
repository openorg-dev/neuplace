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
            // Speed up 24h volume counts and Intelligence Dashboard metrics
            $table->index(['user_id', 'sent_at', 'read_at', 'deleted_at'], 'idx_user_sent_read_deleted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropIndex('idx_user_sent_read_deleted');
        });
    }
};
