<?php

namespace App\Support;

use App\Models\ExtractedEmail;
use Illuminate\Support\Facades\Auth;

class OriginalUrl
{
    public static function forPublicId(?string $publicId): ?string
    {
        $userId = Auth::id();

        if (! $publicId || trim($publicId) === '' || ! $userId) {
            return null;
        }

        $url = ExtractedEmail::withTrashed()
            ->where('user_id', $userId)
            ->where('public_id', $publicId)
            ->value('original_url');

        if (! is_string($url) || $url === '') {
            return null;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }
}
