<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Helpers\SourceDescription;
use App\Support\SsrfGuard;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Fetches a newsletter's own description from its platform publication page
 * (e.g. newsletter@substack.com -> newsletter.substack.com).
 *
 * Privacy constraints:
 *  - Closed platform list so local-parts of personal email addresses are never sent.
 *  - Only the description meta tag is extracted.
 *  - No fallback URLs are probed if the page is missing.
 *  - Neither the handle nor the derived URL is stored or logged.
 */
class NewsletterPlatformPage
{
    /**
     * Sender host to publication page URL template (closed list of verified platforms).
     *
     * @var array<string, string>
     */
    private const PLATFORMS = [
        'substack.com' => 'https://%s.substack.com/',
        'mail.beehiiv.com' => 'https://%s.beehiiv.com/',
    ];

    /**
     * Resolved platform domains stored on the source row.
     *
     * @var array<int, string>
     */
    public const PLATFORM_DOMAINS = ['substack.com', 'beehiiv.com'];

    private const HANDLE_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    public function isPlatformDomain(?string $primaryDomain): bool
    {
        return $primaryDomain !== null && in_array(strtolower($primaryDomain), self::PLATFORM_DOMAINS, true);
    }

    public function urlFor(?string $senderEmail): ?string
    {
        if ($senderEmail === null || substr_count($senderEmail, '@') !== 1) {
            return null;
        }

        [$handle, $host] = explode('@', strtolower(trim($senderEmail)));

        if (! array_key_exists($host, self::PLATFORMS) || ! preg_match(self::HANDLE_PATTERN, $handle)) {
            return null;
        }

        return sprintf(self::PLATFORMS[$host], $handle);
    }

    /**
     * Returns null if the page is missing, blocked, or has no description.
     */
    public function fetchDescription(string $senderEmail): ?string
    {
        $url = $this->urlFor($senderEmail);

        if ($url === null) {
            return null;
        }

        try {
            $response = SsrfGuard::safeGet($url, 10, ['User-Agent' => 'Neuplace/1.0 (+https://neuplace.app)']);
        } catch (\Throwable) {
            return null;
        }

        if (! $response?->successful()) {
            return null;
        }

        return $this->descriptionFrom($response->body());
    }

    public function descriptionFrom(string $html): ?string
    {
        $crawler = new Crawler($html);

        foreach (['meta[property="og:description"]', 'meta[name="description"]'] as $selector) {
            $node = $crawler->filter($selector);
            $content = $node->count() > 0 ? trim((string) $node->first()->attr('content')) : '';

            if ($content !== '') {
                return SourceDescription::clean($content);
            }
        }

        return null;
    }
}
