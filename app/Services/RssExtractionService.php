<?php

namespace App\Services;

use App\Contracts\FeedProvider;
use App\Enums\SourceType;
use App\Exceptions\ExternalServiceException;
use App\Helpers\SourceDescription;
use App\Models\Source;
use App\Support\SsrfGuard;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RssExtractionService implements FeedProvider
{
    /**
     * Normalize feed URL (remove trailing slash, query strings, lowercase).
     */
    public function normalizeUrl(string $url): string
    {
        $url = trim($url);

        // Parse URL
        $parsed = parse_url($url);
        if (! $parsed || ! isset($parsed['host'])) {
            return strtolower($url);
        }

        $scheme = strtolower($parsed['scheme'] ?? 'https');
        $host = strtolower($parsed['host']);
        $path = $parsed['path'] ?? '';

        // Remove trailing slash from path
        $path = rtrim($path, '/');

        $normalized = $scheme.'://'.$host.$path;

        if (isset($parsed['query'])) {
            $normalized .= '?'.$parsed['query'];
        }

        return $normalized;
    }

    /**
     * Fetch content with manual safe redirect following.
     *
     * @throws \Exception
     */
    protected function safeFetch(string $url): Response
    {
        $maxRedirects = 5;
        $currentUrl = $url;
        $hop = 0;

        // Short timeouts to guard against YouTube tarpitting
        $isYouTube = str_contains($url, 'youtube.com');
        $requestTimeout = $isYouTube
            ? config('integrations.rss.limits.youtube_request_timeout', 15)
            : config('integrations.rss.limits.request_timeout', 10);
        $connectTimeout = $isYouTube
            ? config('integrations.rss.limits.youtube_connect_timeout', 5)
            : config('integrations.rss.limits.connect_timeout', 5);
        $maxBytes = config('integrations.rss.limits.max_response_bytes', 5242880);

        while ($hop <= $maxRedirects) {
            $this->validateUrlSafety($currentUrl);

            $parsed = parse_url($currentUrl);
            $host = $parsed['host'];
            $port = $parsed['port'] ?? ($parsed['scheme'] === 'https' ? 443 : 80);

            // Defense in depth: Resolve IP again to prevent TOCTOU attack (IPv4 + IPv6)
            $dnsRecords = @dns_get_record($host, DNS_A | DNS_AAAA);
            if ($dnsRecords === false || empty($dnsRecords)) {
                $resolvedIp = gethostbyname($host);
                if ($resolvedIp === $host) {
                    throw new \Exception('Could not resolve host.');
                }
                $dnsRecords = [['type' => 'A', 'ip' => $resolvedIp]];
            }

            $ip = null;
            foreach ($dnsRecords as $record) {
                $recordIp = $record['ip'] ?? $record['ipv6'] ?? null;
                if (! $recordIp) {
                    continue;
                }

                if (filter_var($recordIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    Log::warning('[SECURITY][SSRF] Blocked attempt to access private IP', ['url' => $currentUrl, 'ip' => $recordIp]);
                    throw new \Exception('Access to private or reserved IP ranges is prohibited.');
                }

                // Prioritize IPv4 (A record) for CURLOPT_RESOLVE
                if (! $ip && isset($record['ip'])) {
                    $ip = $record['ip'];
                }
            }

            // Fallback to IPv6 if no IPv4
            if (! $ip && isset($dnsRecords[0]['ipv6'])) {
                $ip = $dnsRecords[0]['ipv6'];
            }

            if (! $ip) {
                throw new \Exception('Could not resolve host to a valid IP.');
            }

            if (! SsrfGuard::validateUrl($currentUrl)) {
                throw new \Exception('Blocked by SSRF Guard');
            }

            $sendRequest = fn (string $userAgent) => Http::timeout($requestTimeout)
                ->connectTimeout($connectTimeout)
                ->withoutRedirecting() // We follow manually for safety
                ->withOptions([
                    'curl' => [
                        CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"],
                    ],
                    'progress' => function ($downloadTotal, $downloadedBytes, $uploadTotal, $uploadedBytes) use ($maxBytes) {
                        if ($downloadedBytes > $maxBytes) {
                            throw new \Exception("Response exceeded maximum allowed size of {$maxBytes} bytes.");
                        }
                    },
                ])
                ->withHeaders([
                    'Host' => $host,
                    'User-Agent' => $userAgent,
                    'Accept' => 'application/rss+xml, application/xml, text/xml, */*',
                ])
                ->get($currentUrl);

            // Try an honest feed-reader User-Agent first; retry with a browser User-Agent on 403
            // since some sites block one or the other.
            $response = $sendRequest(config('integrations.rss.http.user_agent'));
            if ($response->status() === 403) {
                $response = $sendRequest(config('integrations.rss.http.fallback_user_agent'));
            }

            if ($response->redirect()) {
                $currentUrl = $response->header('Location');
                if (! $currentUrl) {
                    throw new \Exception("Redirected but no Location header found at {$url}");
                }

                // Handle relative redirects
                if (! str_starts_with($currentUrl, 'http')) {
                    $parsed = parse_url($url);
                    $currentUrl = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '').'/'.ltrim($currentUrl, '/');
                }

                $hop++;

                continue;
            }

            return $response;
        }

        throw new \Exception("Too many redirects (max {$maxRedirects}) for {$url}");
    }

    /**
     * Prevent XML Bomb / Billion Laughs attacks by stripping DOCTYPE and ENTITY declarations.
     */
    protected function sanitizeXml(string $content): string
    {
        // Strip DOCTYPE and any internal subset
        $content = preg_replace('/<!DOCTYPE[^\[]*(\[.*?\])?[^>]*>/is', '', $content);
        // Strip any remaining ENTITY declarations
        $content = preg_replace('/<!ENTITY[^>]*>/is', '', $content);

        return $content;
    }

    /**
     * Fetch RSS feed and return formatted items.
     */
    public function fetch(Source $source): Collection
    {
        try {
            $response = $this->safeFetch($source->feed_url);
        } catch (ConnectionException $e) {
            throw new ExternalServiceException(
                message: "Connection timeout or error fetching RSS from {$source->feed_url}. Details: ".$e->getMessage(),
                httpStatus: 408, // 408 Request Timeout
                service: parse_url($source->feed_url, PHP_URL_HOST) ?? 'unknown',
            );
        }

        if (! $response->successful()) {
            throw new ExternalServiceException(
                message: "Failed to fetch RSS from {$source->feed_url}. Status: ".$response->status(),
                httpStatus: $response->status(),
                service: parse_url($source->feed_url, PHP_URL_HOST) ?? 'unknown',
            );
        }

        $content = $response->body();

        $maxBytes = config('integrations.rss.limits.max_response_bytes', 5242880);
        if (strlen($content) > $maxBytes) {
            throw new \Exception("Response exceeded maximum allowed size of {$maxBytes} bytes.");
        }

        $content = $this->sanitizeXml($content);

        $useErrors = libxml_use_internal_errors(true);
        try {
            // SECURITY: LIBXML_NONET prevents XXE - external entities loading
            $xml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useErrors);
        }

        if (! $xml) {
            throw new \Exception("Failed to parse RSS XML from {$source->feed_url}");
        }

        $items = collect();

        // Check if it's Atom or RSS
        if (isset($xml->entry)) {
            // Atom feed
            foreach ($xml->entry as $entry) {
                $items->push($this->formatAtomEntry($entry, $source));
            }
        } elseif (isset($xml->channel->item)) {
            // Standard RSS 2.0
            foreach ($xml->channel->item as $item) {
                $items->push($this->formatRssItem($item, $source));
            }
        }

        return $items;
    }

    /**
     * Validate if a URL is safe to fetch (Blocks SSRF).
     *
     * @throws \Exception
     */
    protected function validateUrlSafety(string $url): void
    {
        $parsed = parse_url($url);

        if (! $parsed) {
            throw new \Exception('Invalid URL format.');
        }

        // 0. Scheme Whitelist (Defense in depth — SSRF)
        $scheme = strtolower($parsed['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'])) {
            Log::warning('[SECURITY][SSRF] Blocked non-HTTP scheme', ['url' => $url, 'scheme' => $scheme]);
            throw new \Exception("Blocked URL scheme: {$scheme}");
        }

        if (! isset($parsed['host'])) {
            throw new \Exception('Invalid URL format.');
        }

        $host = $parsed['host'];
        $port = $parsed['port'] ?? ($parsed['scheme'] === 'https' ? 443 : 80);

        // 1. Port Whitelist
        if (! in_array($port, [80, 443])) {
            throw new \Exception('Unauthorized port requested.');
        }

        // 2. DNS Resolution & IP Check (IPv4 + IPv6)
        $dnsRecords = @dns_get_record($host, DNS_A | DNS_AAAA);

        // Fallback to IPv4-only gethostbyname when dns_get_record fails
        if ($dnsRecords === false || empty($dnsRecords)) {
            $ip = gethostbyname($host);
            if ($ip === $host) {
                throw new \Exception('Could not resolve host.');
            }
            $dnsRecords = [['type' => 'A', 'ip' => $ip]];
        }

        // 3. Reject if any DNS record resolves to a private or reserved IP
        foreach ($dnsRecords as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (! $ip) {
                continue;
            }

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                Log::warning('[SECURITY][SSRF] Blocked private/reserved IP in DNS', [
                    'url' => $url,
                    'ip' => $ip,
                    'record_type' => $record['type'] ?? 'unknown',
                ]);
                throw new \Exception('Access to private or reserved IP ranges is prohibited.');
            }
        }
    }

    protected function formatRssItem($item, Source $source): array
    {
        $title = (string) $item->title;
        $link = (string) $item->link;
        $guid = isset($item->guid) ? (string) $item->guid : null;

        // Date Fallback Chain: pubDate -> dc:date -> now
        $namespaces = $item->getNamespaces(true);
        $rawDate = null;
        if (isset($item->pubDate)) {
            $rawDate = (string) $item->pubDate;
        } elseif (isset($namespaces['dc'])) {
            $dc = $item->children($namespaces['dc']);
            if (isset($dc->date)) {
                $rawDate = (string) $dc->date;
            }
        }

        $sentAt = now();
        if ($rawDate) {
            try {
                $sentAt = Carbon::parse($rawDate)->timezone('UTC');
            } catch (\Exception $e) {
                Log::warning('[RSS Date Parse Failed]', [
                    'source_id' => $source->id,
                    'raw_date' => $rawDate,
                    'item' => $title,
                ]);
            }
        }

        $description = (string) $item->description;

        // Use encoded content if available
        $content = $description;
        if (isset($namespaces['content'])) {
            $contentEncoded = $item->children($namespaces['content']);
            if (isset($contentEncoded->encoded)) {
                $content = (string) $contentEncoded->encoded;
            }
        }

        // --- Featured Image Extraction ---
        $thumbnail = null;

        // 1. Check <enclosure> for image types
        if (isset($item->enclosure)) {
            foreach ($item->enclosure as $enclosure) {
                $type = (string) $enclosure['type'];
                if (str_starts_with($type, 'image/')) {
                    $thumbnail = (string) $enclosure['url'];
                    break;
                }
            }
        }

        // 2. Check Media RSS (media:content or media:thumbnail)
        if (! $thumbnail && isset($namespaces['media'])) {
            $media = $item->children($namespaces['media']);
            if (isset($media->content)) {
                $thumbnail = (string) $media->content->attributes()->url;
            } elseif (isset($media->thumbnail)) {
                $thumbnail = (string) $media->thumbnail->attributes()->url;
            }
        }

        // 3. Fallback: Extract first <img> from content
        if (! $thumbnail && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches)) {
            $thumbnail = $matches[1];
        }

        $id = 'rss:'.($guid ?? hash('sha256', $link));

        return [
            'message_id' => $id,
            'source_type' => SourceType::Rss,
            'status' => 'pending',
            'sender_name' => $source->source_name,
            'sender_email' => 'rss@'.parse_url($source->feed_url, PHP_URL_HOST),
            'sent_at' => $sentAt, // Unified timestamp
            'subject' => $title,
            'body' => $content,
            'thumbnail' => $thumbnail,
            'source_id' => $source->id,
            'original_url' => $link,
            'read_at' => null, // one-way local read state
        ];
    }

    protected function formatAtomEntry($entry, Source $source): array
    {
        $title = (string) $entry->title;

        $link = '';
        if (isset($entry->link)) {
            foreach ($entry->link as $attr) {
                if ((string) $attr['rel'] == 'alternate' || ! (string) $attr['rel']) {
                    $link = (string) $attr['href'];
                    break;
                }
            }
            if (! $link && isset($entry->link['href'])) {
                $link = (string) $entry->link['href'];
            }
        }

        $guid = (string) $entry->id;

        // Date Fallback Chain: published -> updated -> now
        $rawDate = (string) ($entry->published ?? $entry->updated ?? '');
        $sentAt = now();
        if ($rawDate) {
            try {
                $sentAt = Carbon::parse($rawDate)->timezone('UTC');
            } catch (\Exception $e) {
                Log::warning('[Atom Date Parse Failed]', [
                    'source_id' => $source->id,
                    'raw_date' => $rawDate,
                    'item' => $title,
                ]);
            }
        }

        $content = isset($entry->content) ? (string) $entry->content : (string) $entry->summary;

        // --- Featured Image Extraction (Atom) ---
        $thumbnail = null;
        $namespaces = $entry->getNamespaces(true);

        // 1. Check Media RSS for Atom
        if (isset($namespaces['media'])) {
            $media = $entry->children($namespaces['media']);

            // 1a. Direct media:content / media:thumbnail
            if (isset($media->content)) {
                $thumbnail = (string) $media->content->attributes()->url;
            } elseif (isset($media->thumbnail)) {
                $thumbnail = (string) $media->thumbnail->attributes()->url;
            }

            // 1b. YouTube-style: media:group > media:thumbnail
            if (! $thumbnail && isset($media->group)) {
                $group = $media->group->children($namespaces['media']);
                if (isset($group->thumbnail)) {
                    $thumbnail = (string) $group->thumbnail->attributes()->url;
                }
                // media:group > media:description → body fallback
                if (empty($content) && isset($group->description)) {
                    $content = (string) $group->description;
                }
            }
        }

        // 2. Check for links with rel="enclosure"
        if (! $thumbnail && isset($entry->link)) {
            foreach ($entry->link as $linkTag) {
                if ((string) $linkTag['rel'] === 'enclosure' && str_starts_with((string) $linkTag['type'], 'image/')) {
                    $thumbnail = (string) $linkTag['href'];
                    break;
                }
            }
        }

        // 3. Fallback: Extract from content
        if (! $thumbnail && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches)) {
            $thumbnail = $matches[1];
        }

        $id = 'rss:'.($guid ?: hash('sha256', $link));

        return [
            'message_id' => $id,
            'source_type' => SourceType::Rss,
            'status' => 'pending',
            'sender_name' => $source->source_name,
            'sender_email' => 'rss@'.parse_url($source->feed_url, PHP_URL_HOST),
            'sent_at' => $sentAt, // Unified timestamp
            'subject' => $title,
            'body' => $content,
            'thumbnail' => $thumbnail,
            'source_id' => $source->id,
            'original_url' => $link,
            'read_at' => null,
        ];
    }

    /**
     * Fetch only metadata (title, site link) from the feed using a Source model.
     */
    public function getMetadata(Source $source): array
    {
        return $this->getMetadataByUrl($source->feed_url);
    }

    /**
     * Fetch only metadata (title, site link) from a URL directly.
     */
    public function getMetadataByUrl(string $url): array
    {
        $response = $this->safeFetch($url);

        if (! $response->successful()) {
            throw new \Exception("Failed to fetch RSS from {$url}. Status: ".$response->status());
        }

        $content = $response->body();

        $maxBytes = config('integrations.rss.limits.max_response_bytes', 5242880);
        if (strlen($content) > $maxBytes) {
            throw new \Exception("Response exceeded maximum allowed size of {$maxBytes} bytes.");
        }

        $content = $this->sanitizeXml($content);

        $useErrors = libxml_use_internal_errors(true);
        try {
            // SECURITY: LIBXML_NONET prevents XXE
            $xml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useErrors);
        }

        if (! $xml) {
            throw new \Exception("Failed to parse RSS XML from {$url}");
        }

        $title = null;
        $siteUrl = null;
        $description = null;

        if (isset($xml->title)) {
            // Atom
            $title = (string) $xml->title;
            $description = (string) ($xml->subtitle ?? '');
            if (isset($xml->link)) {
                foreach ($xml->link as $link) {
                    if ((string) $link['rel'] == 'alternate' || ! (string) $link['rel']) {
                        $siteUrl = (string) $link['href'];
                        break;
                    }
                }
            }
        } elseif (isset($xml->channel)) {
            // RSS 2.0
            $title = (string) $xml->channel->title;
            $siteUrl = (string) $xml->channel->link;
            $description = (string) ($xml->channel->description ?? '');
        }

        return [
            'title' => trim($title),
            'site_url' => trim($siteUrl),
            'description' => SourceDescription::clean($description),
        ];
    }
}
