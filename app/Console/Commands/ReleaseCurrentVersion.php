<?php

namespace App\Console\Commands;

use App\Services\ChangelogService;
use Illuminate\Console\Command;

class ReleaseCurrentVersion extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'release:current-version {--json : Output as JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Display the current application version from releases.json';

    /**
     * Execute the console command.
     */
    public function handle(ChangelogService $changelogService): int
    {
        $latest = $changelogService->getLatestRelease();

        if (! $latest) {
            $this->error('No releases found in manifest.');

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode([
                'version' => $latest['version'],
                'date' => $latest['date'],
            ]));
        } else {
            $this->line($latest['version']);
        }

        return self::SUCCESS;
    }
}
