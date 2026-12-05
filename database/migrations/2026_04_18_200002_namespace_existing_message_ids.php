<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Safe, idempotent message_id namespacing.
        // Uses || instead of CONCAT() for SQLite compatibility in tests.
        DB::statement("
            UPDATE extracted_emails 
            SET message_id = 'gmail:' || message_id 
            WHERE message_id NOT LIKE 'gmail:%' AND message_id NOT LIKE 'rss:%'
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("
            UPDATE extracted_emails 
            SET message_id = SUBSTR(message_id, 7) 
            WHERE message_id NOT LIKE 'rss:%'
        ");
    }
};
