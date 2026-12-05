<?php

namespace App\Http\Controllers;

use App\Models\ExtractedEmail;
use DOMDocument;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmailRenderController extends Controller
{
    use AuthorizesRequests;

    public function show(Request $request, ExtractedEmail $email)
    {
        $start = microtime(true);
        // \Illuminate\Support\Facades\Log::debug('[Render] DIAGNOSTIC: show started', ['id' => $email->id, 'microtime' => $start]);

        // Signed URL verification (session-free auth on the render subdomain).
        if (! $request->hasValidSignature()) {
            \Illuminate\Support\Facades\Log::warning('[Render] Signature validation failed or brute force attempt', [
                'ip' => $request->ip(),
                'url' => $request->fullUrl(),
            ]);
            abort(403, 'Invalid or expired render token.');
        }

        // IDOR guard: verify user_id against the signed URL parameter.
        $userId = (int) $request->query('uid');

        if ($email->user_id !== $userId) {
            abort(403, 'Unauthorized access to this email.');
        }

        // 1B: Render Endpoint General Rate Limit — Per User
        $renderRateLimitKey = "email_render:{$userId}";
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($renderRateLimitKey, 60)) {
            abort(429, 'Render rate limit exceeded.');
        }
        \Illuminate\Support\Facades\RateLimiter::hit($renderRateLimitKey, 60);

        // RSS/YouTube items keep their body in the database; Gmail bodies are
        // never stored and are fetched on demand.
        $content = $email->body;
        $reconnectRequired = false;

        if (empty($content) && $email->message_id && str_starts_with($email->message_id, 'gmail:')) {
            // 1A: On-demand fetch rate limiting
            $privacyRateLimitKey = "privacy_render:{$email->user_id}";
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($privacyRateLimitKey, 20)) {
                abort(429, 'Too many email fetch requests. Please wait.');
            }
            \Illuminate\Support\Facades\RateLimiter::hit($privacyRateLimitKey, 60);

            $cacheKey = "user:{$email->user_id}:email:{$email->message_id}";

            try {
                $content = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addMinutes(15), function () use ($email) {
                    $extractionService = app(\App\Services\EmailExtractionService::class);

                    return $extractionService->fetchEmailBodyOnDemand($email->user_id, $email->message_id);
                });
            } catch (\App\Exceptions\GoogleReconnectRequiredException $e) {
                $reconnectRequired = true;
                $content = null;
            } catch (\App\Exceptions\GoogleAuthException $e) {
                $reconnectRequired = false;
                $content = null;
            }

            $duration = round((microtime(true) - $start) * 1000, 2);
            \Illuminate\Support\Facades\Log::info("[Email render] ✅ Gmail content ready in controller after {$duration}ms for message: {$email->message_id}");
        }

        if (empty($content)) {
            if ($email->thumbnail && $email->source_type === \App\Enums\SourceType::Rss) {
                $thumbUrl = e($email->thumbnail);
                $videoUrl = e($email->original_url);
                $isYoutube = str_contains($email->original_url ?? '', 'youtube.com') || str_contains($email->original_url ?? '', 'youtu.be');
                $buttonLabel = $isYoutube ? 'Watch on YouTube' : 'View Original';
                $buttonIcon = $isYoutube
                  ? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M19.615 3.184c-3.604-.246-11.631-.245-15.23 0C.488 3.45.029 5.804 0 12c.029 6.185.484 8.549 4.385 8.816 3.6.245 11.626.246 15.23 0C23.512 20.55 23.971 18.196 24 12c-.029-6.185-.484-8.549-4.385-8.816zM9 16V8l8 4-8 4z"/></svg>'
                  : '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" width="18" height="18"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>';

                $content = <<<HTML
        <div style="display:flex;flex-direction:column;align-items:center;gap:2rem;padding:1rem 0;">
          <a href="{$videoUrl}" target="_blank" rel="noopener noreferrer" style="display:block;position:relative;width:100%;max-width:720px;border-radius:16px;overflow:hidden;box-shadow:0 20px 25px -5px rgba(0,0,0,0.3);">
            <img src="{$thumbUrl}" alt="Video thumbnail" style="width:100%;height:auto;display:block;" />
            <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.25);transition:background 0.2s;">
              <div style="width:68px;height:48px;background:rgba(255,0,0,0.85);border-radius:12px;display:flex;align-items:center;justify-content:center;">
                <svg viewBox="0 0 24 24" fill="white" width="28" height="28"><path d="M8 5v14l11-7z"/></svg>
              </div>
            </div>
          </a>
        </div>
        HTML;
            } else {
                if ($email->message_id && str_starts_with($email->message_id, 'gmail:')) {
                    return $this->withRenderSecurityHeaders(response()
                        ->view('updates.fetch-failed', [
                            'reconnectRequired' => $reconnectRequired,
                        ], 200));
                }

                return $this->withRenderSecurityHeaders(response('No content', 200));
            }
        }

        $useErrors = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument;

            // Preserve UTF-8 encoding using HTML-ENTITIES conversion
            @$dom->loadHTML(
                mb_convert_encoding($content ?? '', 'HTML-ENTITIES', 'UTF-8'),
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );

            // Remove <base> tags
            while (($bases = $dom->getElementsByTagName('base'))->length > 0) {
                $bases->item(0)->parentNode->removeChild($bases->item(0));
            }

            // Open links in a new tab and strip javascript: URLs
            foreach ($dom->getElementsByTagName('a') as $a) {
                if ($a instanceof \DOMElement) {
                    $a->setAttribute('target', '_blank');
                    $a->setAttribute('rel', 'noopener noreferrer');

                    $href = trim(strtolower($a->getAttribute('href')));
                    if (str_starts_with($href, 'javascript:')) {
                        $a->removeAttribute('href');
                    }
                }
            }

            // Defense-in-depth: CSP already blocks scripts, but strip them from the DOM too.
            $scripts = $dom->getElementsByTagName('script');
            for ($i = $scripts->length - 1; $i >= 0; $i--) {
                $scripts->item($i)->parentNode->removeChild($scripts->item($i));
            }

            $xpath = new \DOMXPath($dom);

            foreach ($xpath->query('//*[@*[starts-with(translate(name(), "ON", "on"), "on")]]') as $node) {
                for ($i = $node->attributes->length - 1; $i >= 0; $i--) {
                    $attr = $node->attributes->item($i);
                    if (str_starts_with(strtolower($attr->name), 'on')) {
                        $node->removeAttribute($attr->name);
                    }
                }
            }

            // Block data:text/html src attributes to prevent script execution in embedded elements.
            foreach ($xpath->query('//*[@src]') as $node) {
                $src = trim(strtolower($node->getAttribute('src')));
                if (str_starts_with($src, 'data:') && str_contains($src, 'text/html')) {
                    $node->removeAttribute('src');
                }
            }

            $emailStyles = '';

            foreach ($dom->getElementsByTagName('style') as $style) {
                $css = $style->nodeValue;
                if (trim($css) !== '') {
                    $emailStyles .= "<style>{$css}</style>";
                }
            }

            $bodyContent = '';
            $bodyNode = $dom->getElementsByTagName('body')->item(0);

            if ($bodyNode) {
                foreach ($bodyNode->childNodes as $child) {
                    $bodyContent .= $dom->saveHTML($child);
                }
            } else {
                // Fragment render
                $bodyContent = $dom->saveHTML();
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useErrors);
        }

        // --- SECURITY: Sanitize HTML content before rendering ---
        if ($email->source_type === \App\Enums\SourceType::Rss) {
            $bodyContent = \Mews\Purifier\Facades\Purifier::clean($bodyContent);
        }

        $isRss = $email->source_type === \App\Enums\SourceType::Rss;
        $showExcerpt = false;
        $originalUrl = $email->original_url;

        // Avoid duplicating the thumbnail as a featured image when it already appears in the body.
        $showFeaturedImage = $isRss && $email->thumbnail
          && ! str_contains($bodyContent, $email->thumbnail);

        if ($isRss) {
            if (strlen(strip_tags($bodyContent)) < 1000) {
                $showExcerpt = true;
            }
        }

        $duration = (microtime(true) - $start) * 1000;

        \Illuminate\Support\Facades\Log::debug("[Render] DIAGNOSTIC: show finished in {$duration}ms", ['id' => $email->id]);

        /**
         * 6. Blade view with Security Headers
         */
        return $this->withRenderSecurityHeaders(response()
            ->view('updates.show', [
                'email' => $email,
                'bodyContent' => $bodyContent,
                'emailStyles' => $emailStyles,
                'isRss' => $isRss,
                'showExcerpt' => $showExcerpt,
                'showFeaturedImage' => $showFeaturedImage,
                'originalUrl' => $originalUrl,
            ]));
    }

    private function withRenderSecurityHeaders(Response $response): Response
    {
        $response->headers->set('Content-Security-Policy', $this->cspHeader());
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function cspHeader(): string
    {
        return implode('; ', [
            "default-src 'none'",
            'sandbox allow-popups allow-popups-to-escape-sandbox allow-scripts',
            'img-src https: http: data:',
            "style-src 'unsafe-inline'",
            'font-src data:',
            "script-src 'nonce-".app('csp-nonce')."'",
            "frame-src 'none'",
            'frame-ancestors '.config('app.url'),
            "form-action 'none'",
            "base-uri 'none'",
        ]);
    }
}
