<?php

namespace App\Console\Commands;

use App\Services\Ce\CeUpdateService;
use Illuminate\Console\Command;

class CeCheckVersionCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ce:check-version';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check the static CE release manifest for a newer Neuplace CE version';

    public function handle(CeUpdateService $updateService): int
    {
        $latest = $updateService->checkRemoteVersion();

        if ($latest === null) {
            $this->warn('CE version check skipped or unavailable.');

            return self::SUCCESS;
        }

        if ($updateService->isUpdateAvailable()) {
            $this->info("Neuplace CE {$latest['version']} is available (current: {$updateService->currentVersion()}).");
        } else {
            $this->line("Neuplace CE is up to date ({$updateService->currentVersion()}).");
        }

        return self::SUCCESS;
    }
}
