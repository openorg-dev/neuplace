<?php

namespace App\Jobs;

use App\Models\Integration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncYouTubeSubscriptionsDispatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        Log::info('Starting daily YouTube subscriptions sync dispatch.');

        Integration::where('provider', 'youtube')
            ->where('phase', Integration::PHASE_DONE)
            ->chunkById(100, function ($integrations) {
                foreach ($integrations as $integration) {
                    $queue = config('integrations.youtube.sync.queue', 'low');
                    SyncUserYouTubeSubscriptionsJob::dispatch($integration->user_id)
                        ->onQueue($queue);
                }
            });

        Log::info('Completed daily YouTube subscriptions sync dispatch.');
    }
}
