<?php

namespace App\Console\Commands;

use App\Services\SyncOnStartService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncIfStaleCommand extends Command
{
    protected $signature = 'integration:sync-if-stale';

    protected $description = 'Dispatch catch-up integration syncs for stale users and RSS sources on startup';

    public function handle(SyncOnStartService $service): int
    {
        $dispatched = $service->triggerAllStale();

        Log::info("[integration:sync-if-stale] Dispatched Gmail sync for {$dispatched} stale user(s).");
        $this->info("Dispatched stale sync for {$dispatched} user(s).");

        return self::SUCCESS;
    }
}
