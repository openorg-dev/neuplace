<?php

namespace App\Services\Encryption;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

class GoogleTokenEncrypter
{
    protected Encrypter $encrypter;

    public function __construct()
    {
        $key = config('google.token_key');

        if (empty($key)) {
            throw new RuntimeException('GOOGLE_TOKEN_KEY is not set.');
        }

        // Handle base64 encoded keys like Laravel's APP_KEY
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        $this->encrypter = new Encrypter($key, config('app.cipher', 'AES-256-CBC'));
    }

    /**
     * Encrypt the given value.
     */
    public function encrypt(string $value): string
    {
        return $this->encrypter->encrypt($value);
    }

    /**
     * Decrypt the given value.
     */
    public function decrypt(string $payload): ?string
    {
        try {
            return $this->encrypter->decrypt($payload);
        } catch (\Exception $e) {
            return null;
        }
    }
}
