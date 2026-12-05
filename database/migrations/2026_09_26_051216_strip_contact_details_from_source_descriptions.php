<?php

use App\Helpers\SourceDescription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Runs existing source descriptions through SourceDescription::clean() to strip
 * email addresses and phone numbers, since descriptions are shown to all followers.
 *
 * Uses the query builder instead of model events to avoid triggering a Scout sync
 * per row; the search index is refreshed via scout:flush + scout:import.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sources')
            ->whereNotNull('description')
            ->select(['id', 'description'])
            ->orderBy('id')
            ->chunkById(500, function ($sources): void {
                foreach ($sources as $source) {
                    $cleaned = SourceDescription::clean($source->description);

                    if ($cleaned !== $source->description) {
                        DB::table('sources')->where('id', $source->id)->update(['description' => $cleaned]);
                    }
                }
            });
    }

    /**
     * Stripped contact details cannot and should not be restored.
     */
    public function down(): void {}
};
