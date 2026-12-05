<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SubjectCleanupService;
use Illuminate\Console\Command;

class CleanUpdateSubjectsCommand extends Command
{
    protected $signature = 'updates:clean-subjects
        {--user= : Only this user (id)}
        {--dry-run : Show how many rows would change and samples without making changes}';

    protected $description = 'Clean existing update subjects for users with "Clean subjects" enabled (prefixes + leading/trailing emoji)';

    public function handle(SubjectCleanupService $cleanupService): int
    {
        $isDryRun = (bool) $this->option('dry-run');

        $users = User::query()
            ->when($this->option('user'), fn ($query, $userId) => $query->whereKey($userId))
            ->get(['id', 'preferences'])
            ->filter(fn (User $user) => (bool) ($user->preferences['clean_subjects'] ?? false));

        if ($users->isEmpty()) {
            $this->info('No users have "Clean subjects" enabled.');

            return self::SUCCESS;
        }

        $changed = 0;
        $samples = [];

        foreach ($users as $user) {
            $result = $cleanupService->cleanExistingForUser($user->id, $isDryRun);
            $changed += $result['changed'];
            $samples = array_slice([...$samples, ...$result['samples']], 0, 5);
        }

        $this->info(($isDryRun ? 'Would update' : 'Updated')." subjects: {$changed} ({$users->count()} users)");

        if ($samples !== []) {
            $this->table(['Before', 'After'], $samples);
        }

        if ($isDryRun) {
            $this->warn('--dry-run active. No changes made.');
        }

        return self::SUCCESS;
    }
}
