<?php

namespace App\Support;

use App\Models\ExtractedEmail;
use Illuminate\Support\Facades\URL;

class EmailRenderUrl
{
    /**
     * Generate a signed URL for email rendering (the render subdomain has no session cookie).
     */
    public static function generate(ExtractedEmail|string $email, int $userId): string
    {
        $publicId = $email instanceof ExtractedEmail ? $email->public_id : $email;

        return URL::temporarySignedRoute(
            'emails.render',
            now()->addMinutes(30),
            [
                'email' => $publicId,
                'uid' => $userId,
            ],
            absolute: true
        );
    }
}
