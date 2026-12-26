<?php

namespace App\Jobs;

use App\Support\SsrfGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Downloads a source icon from a URL to public storage and updates source_icon to the local path.
 *
 * Caching locally avoids Chrome ORB blocks on external CDN URLs (e.g. yt3.ggpht.com).
 */
class StoreSourceIconFromUrlJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public int $backoff = 10;

    public function __construct(
        public readonly int $sourceId,
        public readonly string $iconUrl,
        public readonly bool $refresh = false,
    ) {
        // Icons are only processed by the container with the icon disk mounted.
        $this->onQueue('icons');
    }

    public function handle(): void
    {
        $filename = "source-icons/{$this->sourceId}.jpg";

        // Skip download if the file exists unless refresh is forced (daily sync refreshes
        // YouTube icon copies to comply with the 30-day cache limit).
        if (! $this->refresh && Storage::disk('public')->exists($filename)) {
            return;
        }

        try {
            // SSRF: validate + IP-pin + re-validate redirects (see SsrfGuard::safeGet).
            $response = SsrfGuard::safeGet(
                $this->iconUrl,
                15,
                ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'],
            );
            if ($response === null) {
                return;
            }

            if (! $response->successful()) {
                Log::warning("StoreSourceIconFromUrlJob: HTTP {$response->status()} for source {$this->sourceId}");

                return;
            }

            $contentType = $response->header('Content-Type', '');
            if (! str_starts_with($contentType, 'image/')) {
                Log::warning("StoreSourceIconFromUrlJob: Non-image content type '{$contentType}' for source {$this->sourceId}");

                return;
            }

            Storage::disk('public')->put($filename, $response->body());

            DB::table('sources')
                ->where('id', $this->sourceId)
                ->update([
                    'source_icon' => '/source-icons/'.$this->sourceId.'.jpg',
                    'updated_at' => now(),
                ]);

        } catch (\Throwable $e) {
            Log::error("StoreSourceIconFromUrlJob failed for source {$this->sourceId}: ".$e->getMessage());
            throw $e; // Allow retry
        }
    }
}
