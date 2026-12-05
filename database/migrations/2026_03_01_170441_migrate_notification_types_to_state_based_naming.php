<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('user_notifications')->where('type', 'like', '%_success')->update([
            'type' => DB::raw("REPLACE(type, '_success', '.completed')"),
        ]);

        DB::table('user_notifications')->where('type', 'like', '%_error')->update([
            'type' => DB::raw("REPLACE(type, '_error', '.failed')"),
        ]);

        DB::table('user_notifications')->where('type', 'like', '%_failed')->update([
            'type' => DB::raw("REPLACE(type, '_failed', '.failed')"),
        ]);

        DB::table('user_notifications')->where('type', 'like', '%_added')->update([
            'type' => DB::raw("REPLACE(type, '_added', '.completed')"),
        ]);

        DB::table('user_notifications')->where('type', 'like', '%_removed')->update([
            'type' => DB::raw("REPLACE(type, '_removed', '.completed')"),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Many-to-one mapping (failed) makes reversal difficult without source data.
    }
};
