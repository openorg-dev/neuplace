<?php

namespace App\View\Components;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\Component;

class Avatar extends Component
{
    public $name;

    public $domain;

    public $size;

    public $imgUrl;

    public function __construct($name, $domain = null, $size = 'md', $imgUrl = null)
    {
        $this->name = $name;
        $this->domain = $domain;
        $this->size = $size;
        $this->imgUrl = $imgUrl ?: $this->resolveFavicon($domain);
    }

    private function resolveFavicon(?string $domain): ?string
    {
        if (! $domain || self::isYouTubeChannel($domain)) {
            return null;
        }

        $cacheKey = "favicon_{$domain}";
        $cached = Cache::get($cacheKey);

        // Return null if missing or pending, and dispatch background fetch
        if ($cached === null || $cached === 'pending') {
            $this->fetchFaviconInBackground($domain);

            return null;
        }

        if ($cached === 'empty') {
            return null;
        }

        return $cached;
    }

    /**
     * Every channel shares YouTube's favicon, so it identifies none of them;
     * a channel without its own icon shows initials instead.
     */
    private static function isYouTubeChannel(string $domain): bool
    {
        return preg_match('#^(www\.)?youtube\.com/.#i', $domain) === 1;
    }

    private function fetchFaviconInBackground(string $domain): void
    {
        // Mark as pending and fetch favicon asynchronously after the response
        if (Cache::get("favicon_{$domain}") === null) {
            Cache::put("favicon_{$domain}", 'pending', now()->addMinutes(5));

            dispatch(function () use ($domain) {
                (new self('temp', $domain))->fetchAndStoreFavicon($domain);
            })->afterResponse();
        }
    }

    private function fetchAndStoreFavicon(string $domain): void
    {
        try {
            $url = "https://t1.gstatic.com/faviconV2?client=SOCIAL&type=FAVICON&fallback_opts=TYPE,SIZE,URL&url=http://{$domain}&size=64";
            $response = Http::timeout(3)->get($url);

            if ($response->successful()) {
                $imageContent = $response->body();
                $imageInfo = getimagesizefromstring($imageContent);

                if ($imageInfo && $imageInfo[0] > 16 && $imageInfo[1] > 16) {
                    $favicon = "data:{$imageInfo['mime']};base64,".base64_encode($imageContent);
                    Cache::put("favicon_{$domain}", $favicon, now()->addDays(30));

                    return;
                }
            }
        } catch (\Exception $e) {
            // ignore failure
        }

        // Store empty marker on failure
        Cache::put("favicon_{$domain}", 'empty', now()->addDays(1));
    }

    public static function preloadFavicons(array $domains): void
    {
        foreach ($domains as $domain) {
            if (self::isYouTubeChannel($domain)) {
                continue;
            }

            $cacheKey = "favicon_{$domain}";

            // Only mark pending if not already cached
            if (! Cache::has($cacheKey)) {
                Cache::put($cacheKey, 'pending', now()->addMinutes(5));

                dispatch(function () use ($domain) {
                    (new self('temp', $domain))->fetchAndStoreFavicon($domain);
                })->afterResponse();
            }
        }
    }

    public function render()
    {
        return view('components.avatar', [
            'imgUrl' => $this->imgUrl,
            'name' => $this->name,
            'size' => $this->size,
        ]);
    }
}
