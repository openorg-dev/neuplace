<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class McpToken extends Model
{
    use HasFactory;

    public const TOKEN_PREFIX = 'np_mcp_';

    public const DEFAULT_EXPIRY_DAYS = 90;

    public const COLLECTION_FAVORITES = 'favorites';

    public const COLLECTION_WATCHLIST = 'watchlist';

    public const COLLECTION_SAVED = 'saved';

    public const COLLECTION_ALL = 'all';

    /**
     * @var list<string>
     */
    public const FIXED_COLLECTIONS = [
        self::COLLECTION_FAVORITES,
        self::COLLECTION_WATCHLIST,
        self::COLLECTION_SAVED,
        self::COLLECTION_ALL,
    ];

    /**
     * @var list<string>
     */
    public const DEFAULT_COLLECTIONS = [
        self::COLLECTION_FAVORITES,
        self::COLLECTION_WATCHLIST,
        self::COLLECTION_SAVED,
    ];

    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'last_four',
        'collections',
        'gmail_consented_at',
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
            'collections' => 'array',
            'gmail_consented_at' => 'datetime',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fixedCollectionLabels(): array
    {
        return [
            self::COLLECTION_FAVORITES => 'Favorites',
            self::COLLECTION_WATCHLIST => 'Watchlist',
            self::COLLECTION_SAVED => 'Saved',
            self::COLLECTION_ALL => 'All updates',
        ];
    }

    public static function collectionLabel(string $key, TaggingVocabulary $vocabulary): ?string
    {
        $fixed = self::fixedCollectionLabels();

        if (isset($fixed[$key])) {
            return $fixed[$key];
        }

        return $vocabulary->tagLabel($key);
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

    public function includesGmail(): bool
    {
        return $this->gmail_consented_at !== null;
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
