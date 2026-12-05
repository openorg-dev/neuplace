<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class UserToken extends Model
{
    protected $fillable = [
        'user_id',
        'access_token',
        'refresh_token',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function accessToken(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $this->decryptToken($value),
            set: fn ($value) => Crypt::encrypt($value),
        );
    }

    protected function refreshToken(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $this->decryptToken($value),
            set: fn ($value) => Crypt::encrypt($value),
        );
    }

    private function decryptToken(string $encryptedValue): ?string
    {
        try {
            return Crypt::decrypt($encryptedValue);
        } catch (DecryptException $e) {
            \Log::error('Token decrypt error: '.$e->getMessage(), [
                'user_id' => $this->user_id,
                'model_id' => $this->id,
            ]);

            return null;
        }
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
