<?php

namespace App\Console\Commands;

use App\Enums\SourceOrigin;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Clears description, thumbnail URL, and stored icon for YouTube channels not
 * refreshed by any connected user within 30 days (Developer Policies III.E.4.c),
 * keeping the source row and RSS URL intact.
 */
class PruneStaleYouTubeChannelsCommand extends Command
{
    protected $signature = 'youtube:prune-stale-channels {--dry-run : Only count what would be cleared}';

    protected $description = 'Clear YouTube channel data that no connected user has refreshed in 30 days';

    public const MAX_AGE_DAYS = 30;

    /** Daily run time (app time zone), also used by the schedule. */
    public const RUNS_AT = '05:00';

    /**
     * The first daily run that clears a channel last refreshed at the given time.
     */
    public static function clearsAt(CarbonImmutable $lastRefresh): CarbonImmutable
    {
        $staleFrom = $lastRefresh->addDays(self::MAX_AGE_DAYS);
        $run = $staleFrom->setTimeFromTimeString(self::RUNS_AT);

        return $run->greaterThan($staleFrom) ? $run : $run->addDay();
    }

    public function handle(): int
    {
        $query = Source::query()
            ->where('origin', SourceOrigin::YouTube)
            ->where(fn ($q) => $q->whereNull('youtube_refreshed_at')
                ->orWhere('youtube_refreshed_at', '<', now()->subDays(self::MAX_AGE_DAYS)))
            ->where(fn ($q) => $q->whereNotNull('description')->orWhereNotNull('source_icon'));

        if ($this->option('dry-run')) {
            $this->info("Would clear {$query->count()} stale YouTube channels.");

            return self::SUCCESS;
        }

        $cleared = 0;

        $query->chunkById(100, function ($sources) use (&$cleared) {
            foreach ($sources as $source) {
                Storage::disk('public')->delete("source-icons/{$source->id}.jpg");
                $source->update(['description' => null, 'source_icon' => null]);
                $cleared++;
            }
        });

        if ($cleared > 0) {
            Log::info('[PruneStaleYouTubeChannels] Cleared stale channel data', ['count' => $cleared]);
        }

        $this->info("Cleared {$cleared} stale YouTube channels.");

        return self::SUCCESS;
    }
}
