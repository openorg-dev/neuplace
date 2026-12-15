<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\SourceClassificationDispatcher;
use App\Services\Tagging\SourceRedescription;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Adds forced ClassifySourceJob instances to the active redescription batch in chunks.
 */
class QueueSourceRedescriptionJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(public readonly int $userId) {}

    public function handle(
        SourceRedescription $redescription,
        AiSettings $aiSettings,
        ?AiConnectionHealth $health = null,
    ): void {
        $batch = $this->batch();

        if (! $batch || $batch->cancelled()) {
            return;
        }

        $health ??= app(AiConnectionHealth::class);

        if (! SourceClassificationDispatcher::isConfigured()) {
            Log::info('Source redescription skipped: AI is not configured', ['user_id' => $this->userId]);

            return;
        }

        $user = User::find($this->userId);
        $provider = $aiSettings->activeProvider();

        if (! $user || ! $user->acceptsAiProvider($provider)) {
            Log::info('Source redescription skipped: no opt-in for active provider', [
                'user_id' => $this->userId,
                'provider' => $provider->value,
            ]);

            return;
        }

        if ($health->blocksJobs()) {
            Log::info('Source redescription skipped: AI connection is blocked', [
                'user_id' => $this->userId,
                'provider' => $provider->value,
            ]);

            return;
        }

        $queued = 0;

        $redescription->query($user)
            ->select('sources.id')
            ->chunkById(200, function ($sources) use ($batch, &$queued): void {
                $jobs = $sources->map(
                    fn (Source $source): ClassifySourceJob => new ClassifySourceJob($source->id, $this->userId, force: true)
                )->all();

                if ($jobs !== []) {
                    $batch->add($jobs);
                    $queued += count($jobs);
                }
            }, 'sources.id', 'id');

        Log::info('Source redescription queued', [
            'user_id' => $this->userId,
            'queued' => $queued,
        ]);
    }
}
