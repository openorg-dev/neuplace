<?php

namespace App\Jobs;

use App\Events\Cache\SourcesChanged;
use App\Helpers\SourceDescription;
use App\Jobs\Middleware\AiRateLimitMiddleware;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Tagging\SourceClassificationDispatcher;
use App\Support\SsrfGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\DomCrawler\Crawler;

class ProcessSourceMetaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public bool $failOnTimeout = true;

    protected int $userId;

    protected int $sourceId;

    protected ?string $senderEmail;

    public function __construct(int $userId, int $sourceId, ?string $senderEmail = null)
    {
        $this->userId = $userId;
        $this->sourceId = $sourceId;
        $this->senderEmail = $senderEmail;
    }

    public function middleware(): array
    {
        return [new AiRateLimitMiddleware];
    }

    public function handle(): void
    {
        $source = null;

        try {
            // Omit sender address from logs to avoid exposing personal names before "@";
            // the domain alone is enough for diagnostics.
            Log::info('ProcessSourceMetaJob started', [
                'source_id' => $this->sourceId,
            ]);

            $source = Source::find($this->sourceId);

            if (! $source) {
                Log::warning('Source not found', ['source_id' => $this->sourceId]);

                return;
            }

            $source->update(['status_meta' => 'processing']);

            $emailForDomain = $this->senderEmail ? strtolower($this->senderEmail) : '';
            $primaryDomain = $this->resolveDomain(rtrim($emailForDomain, '.'));

            if (
                ! $primaryDomain ||
                ! filter_var($primaryDomain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            ) {
                $source->update([
                    'status_meta' => 'failed',
                    'last_processed_meta_at' => now(),
                ]);

                Log::warning('Invalid primary domain', [
                    'source_id' => $this->sourceId,
                    'primary_domain' => $primaryDomain,
                ]);

                // Continue to classification even when metadata fetch fails, since sender_name alone is often enough.
                SourceClassificationDispatcher::dispatchFor($source, $this->userId);

                return;
            }

            // 1. Save primary domain
            if (User::find($this->userId)) {
                $setting = UserSourceSetting::updateOrCreate(
                    [
                        'source_id' => $this->sourceId,
                        'user_id' => $this->userId,
                    ],
                    [
                        'custom_domain' => $primaryDomain,
                        // 'custom_name' => $source->source_name,
                        'updated_at' => now(),
                    ]
                );

                if ($setting->wasRecentlyCreated || $setting->wasChanged()) {
                    SourcesChanged::dispatch($this->userId);
                }
            }

            // 2. Meta fetch
            $meta = $this->fetchMeta($primaryDomain);

            // Uses the shared sanitizer so contact details are stripped and empty results stay null.
            $meta['description'] = SourceDescription::clean($meta['description'] ?? null);

            if (empty($meta['description'])) {
                $source->update([
                    'primary_domain' => $primaryDomain,
                    'description' => null,
                    'source_icon' => $meta['icon'] ?? null,
                    'status_meta' => 'failed',
                    'last_processed_meta_at' => now(),
                ]);

                Log::warning('Primary domain found but meta fetch failed', [
                    'source_id' => $this->sourceId,
                    'primary_domain' => $primaryDomain,
                    'reason' => 'description empty',
                ]);

                // Still dispatch classification; domain and sender name may be enough.
                SourceClassificationDispatcher::dispatchFor($source, $this->userId);

                return;
            }

            $source->update([
                'primary_domain' => $primaryDomain,
                'description' => $meta['description'],
                'source_icon' => $meta['icon'] ?? null,
                'status_meta' => 'success',
                'last_processed_meta_at' => now(),
            ]);

            Log::info('ProcessSourceMetaJob completed', [
                'source_id' => $this->sourceId,
                'primary_domain' => $primaryDomain,
                'status_meta' => 'success',
            ]);

            // Dispatch classification after metadata so it receives the description;
            // opt-in is checked at runtime inside the job to respect setting changes while queued.
            SourceClassificationDispatcher::dispatchFor($source, $this->userId);
        } catch (\Throwable $e) {
            if ($source) {
                $source->update([
                    'status_meta' => 'failed',
                    'last_processed_meta_at' => now(),
                ]);
            }

            Log::error('ProcessSourceMetaJob failed: '.$e->getMessage(), [
                'source_id' => $this->sourceId,
            ]);
            throw $e;
        }
    }

    protected function resolveDomain(?string $email): ?string
    {
        if (! $email) {
            return null;
        }

        try {
            $hostname = substr($email, strpos($email, '@') + 1);
            if (! $hostname) {
                return null;
            }

            Log::info('Domain resolution started', [
                'source_id' => $this->sourceId,
                'hostname' => $hostname,
            ]);

            $primaryDomain = $this->extractWithRules($hostname);
            if ($primaryDomain && $this->isDomainValid($primaryDomain)) {
                Log::info('Primary domain found via rules', [
                    'source_id' => $this->sourceId,
                    'primary_domain' => $primaryDomain,
                ]);

                return $primaryDomain;
            }

            $primaryDomain = $this->getPrimaryDomainViaDNS($hostname);
            if ($primaryDomain && $this->isDomainValid($primaryDomain)) {
                Log::info('Primary domain found via DNS', [
                    'source_id' => $this->sourceId,
                    'primary_domain' => $primaryDomain,
                ]);

                return $primaryDomain;
            }

            Log::warning('No valid primary domain found', [
                'source_id' => $this->sourceId,
                'hostname' => $hostname,
            ]);

            return null;
        } catch (\Exception $e) {
            Log::warning('Domain resolve failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Resolve primary domain using simple heuristic rules.
     */
    private function extractWithRules(string $hostname): ?string
    {
        $knownSubdomains = [
            'mail.',
            'mktg.',
            'email.',
            'em.',
            'e.',
            'newsletter.',
            'news.',
            'info.',
            'contact.',
            'hr.',
            'support.',
            'service.',
            'reply.',
            'replies.',
            'notification.',
            'alert.',
            'no-reply.',
            'noreply.',
        ];

        $cleaned = $hostname;
        foreach ($knownSubdomains as $sub) {
            if (str_starts_with($cleaned, $sub)) {
                $cleaned = substr($cleaned, strlen($sub));
                break;
            }
        }

        $specialCases = [
            'oracle-mail.com' => 'oracle.com',
            'googlemail.com' => 'google.com',
            'yahoomail.com' => 'yahoo.com',
        ];

        if (isset($specialCases[$cleaned])) {
            return $specialCases[$cleaned];
        }

        return $cleaned;
    }

    /**
     * Check primary domain via DNS SOA/MX records.
     */
    private function getPrimaryDomainViaDNS(string $domain): ?string
    {
        try {
            $soaRecords = @dns_get_record($domain, DNS_SOA);

            if (! empty($soaRecords)) {
                return $domain;
            }

            $mxRecords = @dns_get_record($domain, DNS_MX);
            if (! empty($mxRecords)) {
                return $domain;
            }

            return null;
        } catch (\Exception $e) {
            Log::debug('DNS query failed for: '.$domain);

            return null;
        }
    }

    /**
     * Check whether a domain is syntactically valid and has DNS records.
     */
    private function isDomainValid(string $domain): bool
    {
        try {
            if (! filter_var('http://'.$domain, FILTER_VALIDATE_URL)) {
                return false;
            }

            if (! checkdnsrr($domain, 'A') && ! checkdnsrr($domain, 'MX')) {
                Log::warning('Domain has no DNS records', ['domain' => $domain]);

                return false;
            }

            return true;
        } catch (\Exception $e) {
            Log::debug('Domain validation failed: '.$e->getMessage());

            return false;
        }
    }

    private function fetchMeta(string $domain): array
    {
        $description = null;

        try {
            // URL stratejileri
            $urlStrategies = [
                "https://www.{$domain}",
                "https://{$domain}",
                "http://www.{$domain}",
                "http://{$domain}",
            ];

            $response = null;
            $finalUrl = null;

            foreach ($urlStrategies as $url) {
                try {
                    // Domain comes from sender address (untrusted input); safeGet validates every redirect,
                    // pins the resolved IP, and enforces TLS. Blocked requests return null and try the next strategy.
                    $response = SsrfGuard::safeGet($url, 5, [
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                    ]);

                    if ($response?->successful()) {
                        $finalUrl = $url;
                        break;
                    }
                } catch (\Exception $e) {
                    Log::debug("URL strategy failed: {$url} - ".$e->getMessage());

                    continue;
                }
            }

            if (! $response || ! $response->successful()) {
                Log::warning("All URL strategies failed for domain: {$domain}");

                return ['description' => null];
            }

            $html = $response->body();

            if (! mb_check_encoding($html, 'UTF-8')) {
                $html = mb_convert_encoding($html, 'UTF-8', 'auto');
            }

            $crawler = new Crawler($html);
            $description = $this->extractDescription($crawler, $finalUrl);
            $favicon = $this->extractFavicon($crawler, $finalUrl);

            return ['description' => $description, 'icon' => $favicon];
        } catch (\Exception $e) {
            Log::warning("Meta fetch failed for {$domain}: ".$e->getMessage());

            return ['description' => null, 'icon' => null];
        }
    }

    /**
     * Description extraction
     */
    private function extractDescription(Crawler $crawler, string $baseUrl): ?string
    {
        $description = null;

        // Description sources in priority order
        $descriptionSelectors = [
            'meta[property="og:description"]',
            'meta[name="twitter:description"]',
            'meta[name="description"]',
            'meta[property="twitter:description"]',
        ];

        foreach ($descriptionSelectors as $selector) {
            if ($crawler->filter($selector)->count() > 0) {
                $desc = $crawler->filter($selector)->attr('content');
                if (! empty(trim($desc))) {
                    $description = $this->cleanText($desc);
                    break;
                }
            }
        }

        // Fallback: title tag
        if (! $description && $crawler->filter('title')->count() > 0) {
            $title = $crawler->filter('title')->text();
            $description = $this->cleanText($title);
        }

        return $description ?: null;
    }

    private function extractFavicon(Crawler $crawler, string $url): ?string
    {
        $favicon = null;
        $maxSize = 0;

        $favicons = $crawler->filter('link[rel*="apple-touch-icon"]');
        if ($favicons->count() === 0) {
            $favicons = $crawler->filter('link[rel*="icon"]');
        }

        foreach ($favicons as $node) {
            $href = $node->getAttribute('href');
            $sizes = $node->getAttribute('sizes');

            $currentSize = 0;
            if ($sizes && preg_match('/(\d+)x(\d+)/', $sizes, $matches)) {
                $currentSize = max((int) $matches[1], (int) $matches[2]);
            }

            if ($currentSize > $maxSize) {
                $maxSize = $currentSize;
                $favicon = $href;
            }

            if (! $favicon && $href) {
                $favicon = $href;
            }
        }

        if ($favicon) {
            $parsed = parse_url($url);
            $scheme = $parsed['scheme'] ?? 'https';
            $host = $parsed['host'] ?? '';
            $baseUrl = $scheme.'://'.$host;

            if (! preg_match('/^https?:\/\//i', $favicon)) {
                if (Str::startsWith($favicon, '/')) {
                    $favicon = $baseUrl.$favicon;
                } else {
                    $dir = rtrim(dirname($parsed['path'] ?? '/'), '/');
                    $favicon = $baseUrl.$dir.'/'.ltrim($favicon, '/');
                }
            }
        }

        return $favicon ?: null;
    }

    private function cleanText(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
