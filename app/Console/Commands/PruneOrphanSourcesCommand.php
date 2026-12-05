<?php

namespace App\Console\Commands;

use App\Services\OrphanSourceService;
use Illuminate\Console\Command;

/**
 * Prunes orphaned sources older than one day.
 * Newer sources are skipped because some jobs create the source before writing its subscription row.
 */
class PruneOrphanSourcesCommand extends Command
{
    protected $signature = 'sources:prune-orphans {--dry-run : Only count what would be deleted}';

    protected $description = 'Delete sources that no user follows and no user has messages from';

    public function handle(OrphanSourceService $orphans): int
    {
        $query = $orphans->query()->where('created_at', '<', now()->subDay());

        if ($this->option('dry-run')) {
            $this->info("Would delete {$query->count()} orphaned sources.");

            return self::SUCCESS;
        }

        $ids = $query->pluck('id')->all();
        $deleted = $orphans->prune($ids);

        $this->info("Deleted {$deleted} orphaned sources.");

        return self::SUCCESS;
    }
}
