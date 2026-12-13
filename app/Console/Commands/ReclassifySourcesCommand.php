<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ClassifySourceJob;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\Tagging\SourceClassificationDispatcher;
use Illuminate\Console\Command;

/**
 * Re-queues already-classified sources for a user (since ClassifySourceJob skips
 * already-classified sources). Requires --user because sources are shared while
 * opt-in is per-user.
 */
class ReclassifySourcesCommand extends Command
{
    protected $signature = 'tagging:reclassify
        {--user= : ID of an opted-in user who follows the sources}
        {--platform : Substack and beehiiv sources only}
        {--topicless : Sources without a topic only}
        {--dry-run : Count only without queuing}';

    protected $description = 'Queue already-classified sources for forced reclassification';

    public function handle(AiSettings $aiSettings, ?AiConnectionHealth $health = null): int
    {
        $health ??= app(AiConnectionHealth::class);

        if (! SourceClassificationDispatcher::isConfigured()) {
            $this->warn('AI is not configured; nothing queued.');

            return self::SUCCESS;
        }

        $user = User::find((int) $this->option('user'));

        if (! $user) {
            $this->error('An existing user must be provided with --user.');

            return self::FAILURE;
        }

        $provider = $aiSettings->activeProvider();

        if (! $user->acceptsAiProvider($provider)) {
            $this->error("User {$user->id} has not accepted auto-tagging for {$provider->label()}; nothing queued.");

            return self::FAILURE;
        }

        if ($health->blocksJobs()) {
            $this->warn('AI connection is blocked; nothing queued.');

            return self::SUCCESS;
        }

        $query = Source::query()
            ->forUser($user->id)
            ->where('status_tagging', Source::STATUS_SUCCESS)
            ->when($this->option('platform'), fn ($q) => $q->whereIn('primary_domain', NewsletterPlatformPage::PLATFORM_DOMAINS))
            ->when($this->option('topicless'), fn ($q) => $q->whereNull('topic'));

        $count = $query->count();

        if ($this->option('dry-run')) {
            $this->info("Would reclassify {$count} sources (--dry-run, nothing queued).");

            return self::SUCCESS;
        }

        $query->select('sources.id')->chunkById(200, function ($sources) use ($user): void {
            foreach ($sources as $source) {
                ClassifySourceJob::dispatch($source->id, $user->id, force: true)->onQueue('low');
            }
        }, 'sources.id', 'id');

        $this->info("Queued {$count} sources onto the low queue.");

        return self::SUCCESS;
    }
}
