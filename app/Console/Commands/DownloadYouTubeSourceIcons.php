<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class DownloadYouTubeSourceIcons extends Command
{
    protected $signature = 'sources:download-youtube-icons
                                {--dry-run : Show how many records would be affected without making changes}
                                {--limit=0 : Maximum number of records to process (0 = all)}
                                {--force : Re-download already downloaded icons}
                                {--missing-only : Download records with a /source-icons/ path in DB whose file is missing on disk (post-deploy recovery)}';

    protected $description = 'Download yt3.ggpht.com source_icon URLs, save to storage, and update source_icon';

    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');
        $limit = (int) $this->option('limit');
        $force = $this->option('force');
        $missingOnly = $this->option('missing-only');

        if ($missingOnly) {
            // Recovery mode: DB has /source-icons/{id}.jpg but the file is missing on disk.
            $query = DB::table('sources')
                ->where('source_icon', 'like', '/source-icons/%.jpg');
        } else {
            $query = DB::table('sources')
                ->where('source_icon', 'like', '%yt3.ggpht.com%');

            if (! $force) {
                $query->where('source_icon', 'not like', '/source-icons/%.jpg');
            }
        }

        $total = $query->count();
        $this->info("Affected records: {$total}");

        if ($missingOnly) {
            $this->info('--missing-only mode: Records whose file is missing on disk will be re-downloaded.');
        }

        if ($isDryRun) {
            $this->warn('--dry-run active. No changes made.');

            return self::SUCCESS;
        }

        if ($total === 0) {
            $this->info('No records to process.');

            return self::SUCCESS;
        }

        $sources = $query->when($limit > 0, fn ($q) => $q->limit($limit))
            ->get($missingOnly ? ['id', 'source_icon', 'feed_url'] : ['id', 'source_icon']);

        Storage::disk('public')->makeDirectory('source-icons');

        $success = 0;
        $failed = 0;

        $bar = $this->output->createProgressBar($sources->count());
        $bar->start();

        foreach ($sources as $source) {
            $bar->advance();

            $filename = "source-icons/{$source->id}.jpg";

            try {
                if (! $force && Storage::disk('public')->exists($filename)) {
                    DB::table('sources')
                        ->where('id', $source->id)
                        ->update([
                            'source_icon' => '/source-icons/'.$source->id.'.jpg',
                            'updated_at' => now(),
                        ]);
                    $success++;

                    continue;
                }

                // In --missing-only mode source_icon is a local path; resolve thumbnail from feed_url instead.
                if ($missingOnly) {
                    $iconUrl = $this->fetchYouTubeThumbnailFromFeedUrl($source->feed_url ?? '');
                    if (! $iconUrl) {
                        $failed++;

                        continue;
                    }
                } else {
                    $iconUrl = $source->source_icon;
                }

                $response = Http::timeout(15)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    ])
                    ->get($iconUrl);

                if (! $response->successful()) {
                    $failed++;

                    continue;
                }

                $contentType = $response->header('Content-Type');
                if (! str_starts_with($contentType, 'image/')) {
                    $failed++;

                    continue;
                }

                Storage::disk('public')->put($filename, $response->body());

                // Store static .jpg path so nginx can serve it directly
                DB::table('sources')
                    ->where('id', $source->id)
                    ->update([
                        'source_icon' => '/source-icons/'.$source->id.'.jpg',
                        'updated_at' => now(),
                    ]);

                $success++;

            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("✅ Succeeded: {$success}");
        if ($failed > 0) {
            $this->warn("⚠️  Failed: {$failed} (source_icon unchanged, fallback applies)");
        }

        return self::SUCCESS;
    }

    /**
     * Parse channel_id from a YouTube RSS feed_url and fetch its og:image thumbnail URL.
     */
    private function fetchYouTubeThumbnailFromFeedUrl(string $feedUrl): ?string
    {
        if (! $feedUrl) {
            return null;
        }

        parse_str(parse_url($feedUrl, PHP_URL_QUERY) ?? '', $params);
        $channelId = $params['channel_id'] ?? null;

        if (! $channelId) {
            return null;
        }

        try {
            // Bypass YouTube consent page on EU servers using SOCS cookie so og:image is present.
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept-Language' => 'en-US,en;q=0.9',
                    'Cookie' => 'SOCS=CAISNQgDEitib3FfaWRlbnRpdHlmcm9udGVuZHVpc2VydmVyXzIwMjMwODI5LjA3X3AxGgJlbiACGgYIgJnSmgY; CONSENT=PENDING+987',
                ])
                ->get("https://www.youtube.com/channel/{$channelId}");

            if (! $response->successful()) {
                return null;
            }

            if (preg_match('/<meta property="og:image" content="([^"]+)"/', $response->body(), $matches)) {
                $url = html_entity_decode($matches[1]);
                if (str_contains($url, 'ggpht.com') || str_contains($url, 'ytimg.com') || str_starts_with($url, 'https://')) {
                    return $url;
                }
            }

            return null;
        } catch (\Throwable) {
            return null;
        }
    }
}
