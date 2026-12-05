<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Fix extracted_emails table
        Schema::table('extracted_emails', function (Blueprint $table) {
            if (! Schema::hasColumn('extracted_emails', 'base_score')) {
                $table->integer('base_score')->default(0)->after('subject');
            }
            if (! Schema::hasColumn('extracted_emails', 'intelligence_score')) {
                $table->integer('intelligence_score')->default(0)->after('base_score');
            }
        });

        // 2. Fix sources table - Handle duplicates before adding unique index
        $duplicates = DB::table('sources')
            ->select('feed_url')
            ->whereNotNull('feed_url')
            ->groupBy('feed_url')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('feed_url');

        foreach ($duplicates as $url) {
            $ids = DB::table('sources')
                ->where('feed_url', $url)
                ->orderBy('id', 'asc')
                ->pluck('id');

            $keepId = $ids->first();
            $removeIds = $ids->slice(1);

            // Re-assign related data to the one we keep
            DB::table('extracted_emails')->whereIn('source_id', $removeIds)->update(['source_id' => $keepId]);
            DB::table('user_source_settings')->whereIn('source_id', $removeIds)->update(['source_id' => $keepId]);
            DB::table('source_tag')->whereIn('source_id', $removeIds)->update(['source_id' => $keepId]);

            // Delete duplicates
            DB::table('sources')->whereIn('id', $removeIds)->delete();
        }

        Schema::table('sources', function (Blueprint $table) {
            // Check if index already exists
            $conn = Schema::getConnection();
            $dbName = $conn->getDatabaseName();

            $indexExists = false;
            if ($conn->getDriverName() === 'mysql' || $conn->getDriverName() === 'mariadb') {
                $exists = DB::select("
                    SELECT INDEX_NAME 
                    FROM INFORMATION_SCHEMA.STATISTICS 
                    WHERE TABLE_SCHEMA = ? 
                    AND TABLE_NAME = 'sources' 
                    AND INDEX_NAME = 'sources_feed_url_unique'
                ", [$dbName]);
                $indexExists = ! empty($exists);
            } else {
                // For SQLite (testing), just use Doctrine or wrap in try-catch
                try {
                    $table->unique('feed_url', 'sources_feed_url_unique');
                } catch (\Exception $e) {
                    // Ignore if already exists
                }

                return; // Early return since we already added it or it exists
            }

            if (empty($indexExists)) {
                $table->unique('feed_url', 'sources_feed_url_unique');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracted_emails', function (Blueprint $table) {
            $table->dropColumn(['base_score', 'intelligence_score']);
        });

        Schema::table('sources', function (Blueprint $table) {
            $table->dropUnique('sources_feed_url_unique');
        });
    }
};
