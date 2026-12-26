<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\SourceClassificationDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Queues existing followed sources for classification when the user enables the feature.
 *
 * Delegates uniqueness, opt-in checks, and already-tagged skipping to ClassifySourceJob.
 */
class BackfillSourceClassificationJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    /** See ClassifySourceJob::$uniqueFor; a non-expiring lock would silence the source permanently. */
    public int $uniqueFor = 1800;

    public function __construct(public readonly int $userId) {}

    public function uniqueId(): string
    {
        return 'backfill-classification-'.$this->userId;
    }

    public function handle(AiSettings $aiSettings, ?AiConnectionHealth $health = null): void
    {
        $health ??= app(AiConnectionHealth::class);

        if (! SourceClassificationDispatcher::isConfigured()) {
            Log::info('Classification backfill skipped: AI is not configured', ['user_id' => $this->userId]);

            return;
        }

        $user = User::find($this->userId);
        $provider = $aiSettings->activeProvider();

        // Feature may have been disabled or provider changed while this job was queued.
        if (! $user || ! $user->acceptsAiProvider($provider)) {
            Log::info('Classification backfill skipped: no opt-in for active provider', [
                'user_id' => $this->userId,
                'provider' => $provider->value,
            ]);

            return;
        }

        if ($health->blocksJobs()) {
            Log::info('Classification backfill skipped: AI connection is blocked', [
                'user_id' => $this->userId,
                'provider' => $provider->value,
            ]);

            return;
        }

        $queued = 0;

        Source::query()
            ->forUser($this->userId)
            ->where('status_tagging', '!=', Source::STATUS_SUCCESS)
            ->select('sources.id')
            ->chunkById(200, function ($sources) use (&$queued): void {
                foreach ($sources as $source) {
                    ClassifySourceJob::dispatch($source->id, $this->userId)->onQueue('low');
                    $queued++;
                }
            }, 'sources.id', 'id');

        Log::info('Classification backfill queued', [
            'user_id' => $this->userId,
            'queued' => $queued,
        ]);
    }
}
