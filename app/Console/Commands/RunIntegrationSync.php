<?php

namespace App\Console\Commands;

use App\Contracts\IntegrationServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunIntegrationSync extends Command
{
    protected $signature = 'integration:sync';

    protected $description = 'Run integration sync (Gmail/RSS)';

    public function handle(IntegrationServiceInterface $service): int
    {
        $result = $service->sync();
        Log::info('Sync ran via command. Result: '.($result ? '✅ OK' : '❌ Failed'));
        $this->info('Sync completed: '.json_encode($result));

        return self::SUCCESS;
    }
}
