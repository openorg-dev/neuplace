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
        // Update existing records from 'banner' to 'alert'
        DB::table('user_notifications')
            ->where('display_mode', 'banner')
            ->update(['display_mode' => 'alert']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Update existing records back from 'alert' to 'banner'
        DB::table('user_notifications')
            ->where('display_mode', 'alert')
            ->update(['display_mode' => 'banner']);
    }
};
