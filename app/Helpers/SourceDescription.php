<?php

declare(strict_types=1);

namespace App\Helpers;

use Illuminate\Support\Str;

/**
 * Normalizes source descriptions from RSS, YouTube, and publisher meta tags.
 *
 * Strips untrusted HTML, excessive whitespace, and length so the stored text
 * stays safe and bounded for classification and search indexing.
 */
class SourceDescription
{
    public const MAX_LENGTH = 500;

    private const EMAIL_PATTERN = '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u';

    /**
     * Digit-bounded sequence allowing spaces, dots, dashes, and parentheses; requires
     * at least 9 digits to be treated as a phone number so ranges like "1990–2024" remain intact.
     */
    private const PHONE_PATTERN = '/(?<![\p{L}\p{N}])\+?\(?\d[\d\s().-]{6,}\d(?![\p{L}\p{N}])/u';

    private const PHONE_MIN_DIGITS = 9;

    public static function clean(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        $text = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = self::withoutContactDetails($text);
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if ($text === '') {
            return null;
        }

        return Str::limit($text, self::MAX_LENGTH);
    }

    /**
     * Strip email addresses and phone numbers before persisting or sending to AI classification.
     */
    public static function withoutContactDetails(string $text): string
    {
        $text = preg_replace(self::EMAIL_PATTERN, '', $text) ?? $text;

        return preg_replace_callback(
            self::PHONE_PATTERN,
            fn (array $match): string => preg_match_all('/\d/', $match[0]) >= self::PHONE_MIN_DIGITS ? '' : $match[0],
            $text,
        ) ?? $text;
    }
}
