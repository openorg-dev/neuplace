<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleToken extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'google_email',
        'granted_scopes',
        'refresh_token',
        'expires_at',
        'valid',
        'reconnect_required',
        'last_error',
    ];

    protected $hidden = [
        'refresh_token',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'valid' => 'boolean',
        'reconnect_required' => 'boolean',
        'granted_scopes' => 'array',
    ];

    /**
     * Accessor and Mutator for the `refresh_token` attribute.
     * Uses isolated GoogleTokenEncrypter for encryption/decryption.
     */
    protected function refreshToken(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? app(\App\Services\Encryption\GoogleTokenEncrypter::class)->decrypt($value) : null,
            set: fn ($value) => $value ? app(\App\Services\Encryption\GoogleTokenEncrypter::class)->encrypt($value) : null
        );
    }

    /**
     * Returns an array representation of the Google token,
     * including decrypted access and refresh tokens,
     * along with timestamp values for expiration and creation.
     */
    public function getGoogleTokenArray(): array
    {
        return [
            'refresh_token' => $this->refresh_token,
            'expires_at' => $this->expires_at?->timestamp,
            'created' => $this->created_at?->timestamp,
        ];
    }

    /**
     * Defines the inverse relationship to the User model.
     * A GoogleToken belongs to a User.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determines whether the current access token is expired
     * by checking if the `expires_at` timestamp is in the past.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Scope to filter only valid Google tokens.
     * Useful for queries where only still-usable tokens are needed.
     */
    public function scopeValid($query)
    {
        return $query->where('valid', true);
    }

    /**
     * Is Google token valid
     */
    public function isValid(): bool
    {
        return $this->valid;
    }

    /**
     * Check if a specific scope has been granted.
     */
    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->granted_scopes ?? []);
    }

    /**
     * Whether the grant is known to lack any of the given scopes. Tokens saved
     * before scopes were recorded have none stored, which says nothing either way.
     *
     * @param  array<string>  $scopes
     */
    public function lacksScopes(array $scopes): bool
    {
        return ! empty($this->granted_scopes)
            && array_diff($scopes, $this->granted_scopes) !== [];
    }
}
