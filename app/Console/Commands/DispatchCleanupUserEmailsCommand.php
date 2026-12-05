<?php

namespace App\Console\Commands;

use App\Jobs\CleanupUserEmailsJob;
use App\Models\User;
use Illuminate\Console\Command;

class DispatchCleanupUserEmailsCommand extends Command
{
    protected $signature = 'emails:dispatch-cleanup';

    protected $description = 'Dispatch CleanupUserEmailsJob for all users';

    public function handle(): int
    {
        User::query()->chunkById(100, function ($users) {
            foreach ($users as $user) {
                CleanupUserEmailsJob::dispatch($user);
            }
        });

        $this->info('Dispatched email cleanup jobs for all users.');

        return self::SUCCESS;
    }
}
