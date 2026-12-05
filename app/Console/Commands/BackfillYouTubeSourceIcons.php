<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillYouTubeSourceIcons extends Command
{
    protected $signature = 'sources:backfill-youtube-icons {--dry-run : Show how many rows would be affected without making changes}';

    protected $description = 'Upgrade yt3.ggpht.com source_icon URLs from s88 to s240';

    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');

        $total = DB::table('sources')
            ->where('source_icon', 'like', '%yt3.ggpht.com%')
            ->where('source_icon', 'like', '%=s88-%')
            ->count();

        $this->info("Affected records: {$total}");

        if ($total === 0) {
            $this->info('No records to update.');

            return self::SUCCESS;
        }

        if ($isDryRun) {
            $this->warn('--dry-run active. No changes made.');

            return self::SUCCESS;
        }

        // Upgrade yt3.ggpht.com size parameter from s88 (88x88) to s240 (240x240)
        $updated = DB::table('sources')
            ->where('source_icon', 'like', '%yt3.ggpht.com%')
            ->where('source_icon', 'like', '%=s88-%')
            ->update([
                'source_icon' => DB::raw("REPLACE(source_icon, '=s88-', '=s240-')"),
                'updated_at' => now(),
            ]);

        $this->info("✅ {$updated} records updated (s88 → s240).");

        $sample = DB::table('sources')
            ->where('source_icon', 'like', '%yt3.ggpht.com%')
            ->where('source_icon', 'like', '%=s240-%')
            ->limit(3)
            ->pluck('source_icon');

        $this->newLine();
        $this->line('Sample updated URLs:');
        foreach ($sample as $url) {
            $this->line('  '.$url);
        }

        return self::SUCCESS;
    }
}
