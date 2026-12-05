<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SourceOrigin;
use App\Jobs\FetchFeedMetadataJob;
use App\Models\Source;
use Illuminate\Console\Command;

/**
 * Backfills missing descriptions for non-YouTube RSS sources from their feeds.
 */
class BackfillSourceDescriptionsCommand extends Command
{
    protected $signature = 'sources:backfill-descriptions
        {--dry-run : Show what would be done without making changes}
        {--limit= : Maximum number of sources to process}';

    protected $description = 'Refetch feed metadata for RSS sources with empty descriptions';

    public function handle(): int
    {
        $query = Source::query()
            ->where('source_type', 'rss')
            ->where(fn ($q) => $q->where('origin', '!=', SourceOrigin::YouTube->value)->orWhereNull('origin'))
            ->whereNotNull('feed_url')
            ->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''));

        if ($limit = $this->option('limit')) {
            $query->limit((int) $limit);
        }

        $sources = $query->get();

        if ($sources->isEmpty()) {
            $this->info('No RSS sources with missing descriptions.');
            $this->reportOtherKinds();

            return self::SUCCESS;
        }

        $this->line('RSS sources with missing descriptions: <info>'.$sources->count().'</info>');

        foreach ($sources as $source) {
            // Print host only; some feed URLs contain personal access tokens (e.g. Reddit user feeds).
            $this->line('  '.$source->source_name.'  ('.(parse_url((string) $source->feed_url, PHP_URL_HOST) ?: 'unknown').')');

            if (! $this->option('dry-run')) {
                FetchFeedMetadataJob::dispatch($source)->onQueue('low');
            }
        }

        if ($this->option('dry-run')) {
            $this->comment('Dry run — no jobs were queued.');
        } else {
            $this->info('Queued feed metadata for '.$sources->count().' sources.');
        }

        $this->reportOtherKinds();

        return self::SUCCESS;
    }

    /**
     * Report counts for YouTube and email sources, which are populated via separate paths.
     */
    private function reportOtherKinds(): void
    {
        $youtube = Source::where('origin', SourceOrigin::YouTube->value)
            ->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''))
            ->count();

        $email = Source::where('source_type', 'email')
            ->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''))
            ->count();

        $this->newLine();
        $this->line("YouTube sources still without descriptions: {$youtube} — populated during daily subscription sync.");
        $this->line("Email sources still without descriptions: {$email} — where metadata could not be fetched from the publisher's site.");
        $this->newLine();
        $this->comment('Classification does not refresh automatically once descriptions are filled:');
        $this->comment('already-tagged sources are not reprocessed. An explicit forced');
        $this->comment('pass is required to use the new descriptions.');
    }
}
