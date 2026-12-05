<?php

namespace App\Helpers;

class EmailHelper
{
    public static function sanitize(?string $email): ?string
    {
        if (! $email) {
            return null;
        }

        $normalized = mb_strtolower(trim($email));

        return filter_var($normalized, FILTER_VALIDATE_EMAIL) ? $normalized : null;
    }
}
