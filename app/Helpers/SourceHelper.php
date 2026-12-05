<?php

namespace App\Helpers;

class SourceHelper
{
    /**
     * Normalize and sanitize source names.
     */
    public static function sanitizeName(?string $name): ?string
    {
        if (empty($name)) {
            return null;
        }

        // Keep only allowed characters
        $sanitized = preg_replace('/[^\p{L}\p{N}\s\-_\.@]/u', '', $name);
        // Collapse multiple spaces into one
        $sanitized = preg_replace('/\s+/', ' ', $sanitized);

        return trim($sanitized);
    }
}
