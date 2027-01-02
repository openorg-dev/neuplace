<?php

namespace App\Models;

use App\Enums\AiProvider;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const DEFAULT_RETENTION_SETTINGS = [
        'updates' => 30,
        'read' => 30,
        'saved' => 0,
        'trash_keep' => 14,
        'auto_read' => 0,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'timezone',
        'last_synced_at',
        'retention_settings',
        'preferences',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'retention_settings' => 'array',
            'email_verified_at' => 'datetime',
            'email_changed_at' => 'datetime',
            'password' => 'hashed',
            'last_synced_at' => 'datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }

    // User's Google auth token
    public function googleToken(): HasOne
    {
        return $this->hasOne(GoogleToken::class);
    }

    // User's extracted emails from gmail
    public function extractedEmails()
    {
        return $this->hasMany(ExtractedEmail::class);
    }

    // check user wheter has googleToken or not
    public function scopeWithGoogleAccess($query)
    {
        return $query->has('googleToken');
    }

    public function sources()
    {
        return $this->belongsToMany(Source::class, 'user_source_settings', 'user_id', 'source_id');
    }

    public function sourceSettings()
    {
        return $this->hasMany(UserSourceSetting::class);
    }

    public function pinnedSources()
    {
        return $this->hasManyThrough(
            Source::class,
            UserSourceSetting::class,
            'user_id',
            'id',
            'id',
            'source_id'
        )->where('user_source_settings.is_pinned', true);
    }

    public function favoriteSources()
    {
        return $this->belongsToMany(Source::class, 'user_source_settings', 'user_id', 'source_id')
            ->where('user_source_settings.is_favorite', true)
            ->whereNull('user_source_settings.deleted_at');
    }

    public function favorites()
    {
        return $this->belongsToMany(Source::class, 'favorites')
            ->withTimestamps();
    }

    public function notifications()
    {
        return $this->hasMany(UserNotification::class);
    }

    public function mcpTokens()
    {
        return $this->hasMany(McpToken::class);
    }

    public function getRetentionSettings(): array
    {
        return array_merge(
            self::DEFAULT_RETENTION_SETTINGS,
            $this->retention_settings ?? []
        );
    }

    /**
     * Check if the user wants to receive a specific type of notification.
     * Missing keys default to true (opt-in).
     */
    public function wantsNotification(string $type): bool
    {
        $prefs = $this->preferences ?? [];
        $notifications = $prefs['notifications'] ?? [];

        // Check if the specific type exists, otherwise default to true
        return array_key_exists($type, $notifications) ? (bool) $notifications[$type] : true;
    }

    /**
     * When Spotlight and Pulse start speaking: a few days after Gmail was first
     * connected. Null when Gmail was never connected.
     */
    public function spotlightLearningEndsAt(): ?Carbon
    {
        $connectedAt = Integration::where('user_id', $this->id)
            ->where('provider', 'gmail')
            ->value('created_at');

        return $connectedAt
          ? Carbon::parse($connectedAt)->addDays((int) config('spotlight.learning_days', 3))
          : null;
    }

    public function isLearningSources(): bool
    {
        return $this->spotlightLearningEndsAt()?->isFuture() ?? false;
    }

    /**
     * Whether the user opted in to Auto Tagging. Tags live on shared sources,
     * so a user who has not opted in is shown no tags at all, including ones
     * produced for other users.
     */
    public function usesAutoTagging(): bool
    {
        return (bool) ($this->preferences['auto_tagging'] ?? false);
    }

    public function acceptsAiProvider(AiProvider $provider): bool
    {
        if (! $this->usesAutoTagging()) {
            return false;
        }

        $accepted = $this->preferences['auto_tagging_provider'] ?? AiProvider::Gemini->value;

        return $accepted === $provider->value;
    }

    public function showsPulse(): bool
    {
        return (bool) ($this->preferences['home_feed']['pulse'] ?? true);
    }

    public function showsSpotlight(): bool
    {
        return (bool) ($this->preferences['home_feed']['spotlight'] ?? true);
    }

    /**
     * Persist a single top-level preference key without overwriting sibling keys.
     */
    public function setPreference(string $key, mixed $value): void
    {
        DB::transaction(function () use ($key, $value) {
            $fresh = self::query()->whereKey($this->getKey())->lockForUpdate()->first();
            if (! $fresh) {
                return;
            }

            $prefs = $fresh->preferences ?? [];
            $prefs[$key] = $value;
            $fresh->forceFill(['preferences' => $prefs])->save();
            $this->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    public function dismissedUpdates()
    {
        return $this->hasMany(DismissedUpdate::class);
    }

    /**
     * 🌌 Get the user's current background image URL.
     * Fallbacks to the industrial space default if none is set.
     * Cached to improve performance and reduce overhead.
     */
    public function getBackgroundImageUrlAttribute(): string
    {
        return Cache::rememberForever("user_{$this->id}_bg_url", function () {
            $prefs = $this->preferences['appearance'] ?? [];
            $showBackground = $prefs['show_background'] ?? true;

            if (! $showBackground) {
                return '';
            }

            $custom = $prefs['background_image_path'] ?? null;

            if ($custom && Storage::disk('public')->exists($custom)) {
                return asset('storage/'.$custom);
            }

            // Default Background Image (Higher Quality)
            return asset('img/pexels-zelch-30596223.jpg');
        });
    }
}
