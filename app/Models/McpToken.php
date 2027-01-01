<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class McpToken extends Model
{
    use HasFactory;

    public const TOKEN_PREFIX = 'np_mcp_';

    public const DEFAULT_EXPIRY_DAYS = 90;

    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'last_four',
        'topics',
        'include_email_text',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'topics' => 'array',
            'include_email_text' => 'boolean',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function generateSecret(): string
    {
        return self::TOKEN_PREFIX.Str::random(40);
    }

    public static function hashSecret(string $plainTextToken): string
    {
        return hash('sha256', $plainTextToken);
    }

    public function isActive(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->lte(now())) {
            return false;
        }

        return true;
    }

    public function revoke(): bool
    {
        return $this->forceFill([
            'revoked_at' => now(),
        ])->save();
    }
}
