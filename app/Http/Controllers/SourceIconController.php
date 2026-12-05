<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Serves source icons from local storage with HTTP cache headers.
 *
 * Uses a dedicated route because `php artisan serve` omits cache headers on
 * `/storage/*` and Nginx would otherwise require separate prod configuration.
 */
class SourceIconController extends Controller
{
    /** 7 days in seconds. */
    private const CACHE_TTL = 604800;

    public function show(Request $request, int $sourceId): Response
    {
        $path = "source-icons/{$sourceId}.jpg";
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            abort(404);
        }

        $lastModified = $disk->lastModified($path);
        $size = $disk->size($path);
        $etag = '"'.md5("{$lastModified}-{$size}").'"';

        $ifNoneMatch = $request->header('If-None-Match');
        if ($ifNoneMatch && $ifNoneMatch === $etag) {
            return response('', 304)
                ->withHeaders($this->cacheHeaders($etag, $lastModified));
        }

        $ifModifiedSince = $request->header('If-Modified-Since');
        if ($ifModifiedSince && strtotime($ifModifiedSince) >= $lastModified) {
            return response('', 304)
                ->withHeaders($this->cacheHeaders($etag, $lastModified));
        }

        return response($disk->get($path), 200)
            ->withHeaders(array_merge(
                $this->cacheHeaders($etag, $lastModified),
                ['Content-Type' => 'image/jpeg'],
            ));
    }

    private function cacheHeaders(string $etag, int $lastModified): array
    {
        return [
            'Cache-Control' => 'public, max-age='.self::CACHE_TTL.', stale-while-revalidate=86400',
            'ETag' => $etag,
            'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
            'Vary' => 'Accept-Encoding',
        ];
    }
}
