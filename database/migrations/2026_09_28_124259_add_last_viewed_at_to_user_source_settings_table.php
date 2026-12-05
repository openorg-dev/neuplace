<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tracks when the source page was last opened so the sidebar unread dot
     * only highlights messages arriving after this migration.
     */
    public function up(): void
    {
        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->timestamp('last_viewed_at')->nullable()->after('watchlist_type');
        });

        DB::table('user_source_settings')->update(['last_viewed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('user_source_settings', function (Blueprint $table) {
            $table->dropColumn('last_viewed_at');
        });
    }
};
