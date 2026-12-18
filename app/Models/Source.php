<?php

namespace App\Models;

use App\View\Components\Avatar;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Laravel\Scout\Searchable;

class Source extends Model
{
    use HasFactory, Searchable;

    const STATUS_PENDING = 'pending';

    const STATUS_PROCESSING = 'processing';

    const STATUS_SUCCESS = 'success';

    const STATUS_FAILED = 'failed';

    const GENERIC_NAMES = [
        'feeds', 'rss', 'index', 'atom', 'xml', 'news', 'blog', 'updates', 'feed',
    ];

    protected $appends = ['is_favorited', 'is_penalized'];

    protected $hidden = ['email_name'];

    protected $fillable = [
        'source_type',
        'origin',
        'source_name',
        'slug',
        'name',
        'description',
        'topic',
        'purpose',
        'source_icon',
        'primary_domain',
        'feed_url',
        'status_meta',
        'last_processed_meta_at',
        'status_tagging',
        'last_processed_tagging_at',
        'last_activity_at',
        'youtube_refreshed_at',
    ];

    protected $casts = [
        'source_type' => \App\Enums\SourceType::class,
        'origin' => \App\Enums\SourceOrigin::class,
        'last_processed_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'youtube_refreshed_at' => 'datetime',
    ];

    public function searchableAs()
    {
        return 'sources';
    }

    public function toSearchableArray()
    {
        if (config('scout.driver') === 'database') {
            return [
                'source_name' => $this->source_name,
                'description' => $this->description,
                'primary_domain' => $this->primary_domain,
                'topic' => $this->topic,
                'purpose' => $this->purpose,
            ];
        }

        return array_merge($this->toArray(), [
            'id' => (string) $this->id,
            'source_name' => $this->source_name,
            'created_at' => clone $this->created_at ? $this->created_at->timestamp : 0,
            '__soft_deleted' => 0,
        ]);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Canonical avatar URL for this source.
     *
     * Priority:
     *   1. source_icon (DB — set by StoreSourceIconFromUrlJob, persistent)
     *      yt3.ggpht.com URLs are blocked by ORB and rewritten to /source-icons/{id}.jpg
     *   2. Cache-backed favicon (set by Avatar component, 30-day TTL)
     *   3. null (triggers client-side Alpine.js fallback)
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (! empty($this->source_icon)) {
            // yt3.ggpht.com URLs are blocked by browser ORB; serve from local path instead
            // (UI falls back to initials via x-on:error if the file is missing).
            if (str_contains($this->source_icon, 'yt3.ggpht.com')) {
                return "/source-icons/{$this->id}.jpg";
            }

            return $this->source_icon;
        }

        return (new Avatar($this->source_name, $this->primary_domain))->imgUrl;
    }

    /**
     * Get the full URL for primary domain
     *
     * Converts stored domain (e.g., "netflix.com") to full URL format
     * with https protocol for secure linking.
     *
     * @return string
     */
    public function getPrimaryDomainUrlAttribute()
    {
        return "https://www.{$this->primary_domain}";
    }

    /**
     * Get the display name for the source with custom name support
     * If a custom name exists, it returns that; otherwise, it falls back to the default source name.
     *
     * Usage: $source->display_name
     */
    /**
     * Display name - FIXED
     */
    public function getDisplayNameAttribute(): string
    {
        $customName = $this->user_custom_name;

        return $customName ?? $this->source_name;
    }

    public function getDisplayDomainAttribute(): string
    {
        $userSetting = $this->userSettings->first();

        return $userSetting?->custom_domain ?? $this->primary_domain ?? 'No domain';
    }

    public function updates()
    {
        return $this->hasMany(ExtractedEmail::class);
    }

    public function userSettings()
    {
        return $this->hasMany(UserSourceSetting::class, 'source_id')
            ->whereNull('deleted_at');
    }

    public function userSetting($userId)
    {
        return $this->userSettings
            ->where('user_id', $userId)
            ->first();
    }

    public function userSettingForUser(int $userId)
    {
        $userId ??= auth()->id();

        return $this->hasOne(UserSourceSetting::class, 'source_id')
            ->where('user_id', $userId)
            ->whereNull('deleted_at');
    }

    /**
     * Sources displayed under this tag in the UI.
     * Type tags only match sources without a topic; "Uncategorized" matches
     * classified sources that have neither a topic nor a type.
     */
    public function scopeShownUnderTag($query, string $tag)
    {
        if (app(\App\Services\Tagging\TaggingVocabulary::class)->isValidTopic($tag)) {
            return $query->where('sources.topic', $tag);
        }

        if ($tag === \App\Services\Tagging\TaggingVocabulary::UNCATEGORIZED) {
            return $query->where('sources.status_tagging', self::STATUS_SUCCESS)
                ->whereNull('sources.topic')
                ->whereNull('sources.purpose');
        }

        return $query->whereNull('sources.topic')->where('sources.purpose', $tag);
    }

    /**
     * Sources matching any of the given browsable tags (topic, purpose, or uncategorized).
     *
     * @param  array<int, string>  $tags
     */
    public function scopeShownUnderTags($query, array $tags)
    {
        $vocabulary = app(\App\Services\Tagging\TaggingVocabulary::class);
        $topics = [];
        $purposes = [];
        $includeUncategorized = false;

        foreach ($tags as $tag) {
            if ($vocabulary->isValidTopic($tag)) {
                $topics[] = $tag;
            } elseif ($tag === \App\Services\Tagging\TaggingVocabulary::UNCATEGORIZED) {
                $includeUncategorized = true;
            } elseif ($vocabulary->isBrowsablePurpose($tag)) {
                $purposes[] = $tag;
            }
        }

        if ($topics === [] && $purposes === [] && ! $includeUncategorized) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($outer) use ($topics, $purposes, $includeUncategorized) {
            if ($topics !== []) {
                $outer->orWhereIn('sources.topic', $topics);
            }

            if ($purposes !== []) {
                $outer->orWhere(fn ($q) => $q->whereNull('sources.topic')->whereIn('sources.purpose', $purposes));
            }

            if ($includeUncategorized) {
                $outer->orWhere(fn ($q) => $q->where('sources.status_tagging', self::STATUS_SUCCESS)
                    ->whereNull('sources.topic')
                    ->whereNull('sources.purpose'));
            }
        });
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->whereHas(
            'userSettings',
            fn ($q) => $q->where('user_id', $userId)
        );
    }

    public function scopeWithEngagementCounts(Builder $query, int $userId)
    {
        return $query->withCount([
            'updates as total_emails_count' => fn ($q) => $q->where('user_id', $userId),
            'updates as read_emails_count' => fn ($q) => $q->where('user_id', $userId)->whereNotNull('read_at'),
            'updates as unread_emails_count' => fn ($q) => $q->where('user_id', $userId)->whereNull('read_at'),
            'updates as engaged_emails_count' => fn ($q) => $q->where('user_id', $userId)->whereNotNull('engaged_at'),
        ]);
    }

    public function scopeWithUnreadCount(Builder $query, int $userId)
    {
        return $query->withCount([
            'updates as unread_count' => function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->whereNull('read_at');
            },
        ]);
    }

    public function scopeWithUserSettings(Builder $query, int $userId)
    {
        return $query->with([
            'userSettings' => fn ($q) => $q->where('user_id', $userId)->whereNull('deleted_at'),
        ]);
    }

    public function scopeWithLastEmailSent(Builder $query, int $userId)
    {
        if (is_null($query->getQuery()->columns)) {
            $query->select($query->getQuery()->from.'.*');
        }

        return $query->addSelect([
            // MAX() lets MySQL use the (user, source, sent_at) index. With ORDER BY sent_at LIMIT 1
            // it walked the index of all emails by date, once per source.
            'last_email_sent' => ExtractedEmail::selectRaw('MAX(sent_at)')
                ->whereColumn('source_id', 'sources.id')
                ->where('user_id', $userId),
        ]);
    }

    public function scopeOrderByLastEmailSent($query, $userId)
    {
        return $query->withLastEmailSent((int) $userId)
            ->orderByDesc('last_email_sent')
            ->orderBy('sources.id');
    }

    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'favorites')
            ->withTimestamps();
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function isFavorited(?User $user = null): bool
    {
        $userId = $user ? $user->id : auth()->id();

        if (! $userId) {
            return false;
        }

        if ($this->relationLoaded('userSettings')) {
            $setting = $this->userSettings->where('user_id', $userId)->first();
            if ($setting) {
                return (bool) $setting->is_favorite;
            }
        }

        return UserSourceSetting::where('user_id', $userId)
            ->where('source_id', $this->id)
            ->where('is_favorite', true)
            ->exists();
    }

    public function getIsFavoritedAttribute()
    {
        if (! auth()->check()) {
            return false;
        }

        return $this->isFavorited();
    }

    /**
     * Get user custom name - FIXED
     */
    /**
     * Slug for a YouTube channel source. Unchanged for ordinary titles (existing slugs are
     * rewritten on every sync, so the format must stay stable); only a title long enough
     * to overflow the 255-character column is shortened, keeping the channel suffix.
     */
    public static function youtubeSlug(string $title, string $channelId): string
    {
        $slug = \Illuminate\Support\Str::slug($title.'-yt-'.substr($channelId, -6));

        if (strlen($slug) <= 255) {
            return $slug;
        }

        $suffix = \Illuminate\Support\Str::slug('yt-'.substr($channelId, -6));

        return rtrim(substr($slug, 0, 254 - strlen($suffix)), '-').'-'.$suffix;
    }

    public function getUserCustomNameAttribute(): ?string
    {
        if (! auth()->check()) {
            return null;
        }

        if ($this->relationLoaded('userSettings')) {
            $setting = $this->userSettings->first();

            return $setting?->custom_name ?? null;
        }

        return null;
    }

    public function getIsMutedAttribute(): bool
    {
        if ($this->relationLoaded('userSettings')) {
            $setting = $this->userSettings->first();

            return $setting?->status === 'disabled';
        }

        return false;
    }

    public function getIsPenalizedAttribute(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        if ($this->relationLoaded('userSettings')) {
            $setting = $this->userSettings->where('user_id', auth()->id())->first();

            return $setting && $setting->intelligence_weight < 1.0;
        }

        return UserSourceSetting::where('user_id', auth()->id())
            ->where('source_id', $this->id)
            ->where('intelligence_weight', '<', 1.0)
            ->exists();
    }

    public function getIsPinnedAttribute(): bool
    {
        if ($this->relationLoaded('userSettings')) {
            $setting = $this->userSettings->first();

            return (bool) $setting?->is_pinned;
        }

        return false;
    }

    /**
     * Determine if the source name is generic or missing,
     * indicating it needs metadata enrichment.
     */
    public function needsMetadataEnrichment(): bool
    {
        if (empty($this->source_name)) {
            return true;
        }

        $name = strtolower(trim($this->source_name));

        // Case 1: Known generic names
        if (in_array($name, self::GENERIC_NAMES)) {
            return true;
        }

        // Case 2: Domain-like names (fallback from AddSource)
        // e.g. "news.ycombinator.com" or "example.com"
        // Check for dots and absence of spaces
        if (str_contains($name, '.') && ! str_contains($name, ' ')) {
            // Additional check: exclude if it's already a known good name that happens to have a dot
            // Most site titles from feeds won't be just a domain name.
            return true;
        }

        return false;
    }

    /**
     * Check if this source originates from a YouTube channel.
     * Used for UI differentiation (e.g., showing a YouTube icon on updates).
     */
    public function getIsYoutubeAttribute(): bool
    {
        return $this->origin === \App\Enums\SourceOrigin::YouTube;
    }

    public function scopeByOrigin($query, \App\Enums\SourceOrigin $origin)
    {
        return $query->where('origin', $origin);
    }
}
