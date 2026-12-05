<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * YouTube API data (channel description, thumbnail) may be cached for at most
 * 30 days without refresh (Developer Policies III.E.4.c); updated_at also
 * changes on unrelated jobs. Existing rows default to now() so unfollowed
 * channels expire after 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->timestamp('youtube_refreshed_at')->nullable()->after('last_activity_at');
        });

        DB::table('sources')->where('origin', 'youtube')->update(['youtube_refreshed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropColumn('youtube_refreshed_at');
        });
    }
};
