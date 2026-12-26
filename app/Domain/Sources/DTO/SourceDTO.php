<?php

namespace App\Domain\Sources\DTO;

use App\Models\Source;
use App\Models\UserSourceSetting;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;

class SourceDTO implements Arrayable
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $domain,
        public ?string $slug,
        public ?string $source_name,
        public ?string $primary_domain,
        public ?string $custom_name,
        public ?string $custom_domain,
        public ?string $avatar_url,
        public ?string $source_icon,
        public bool $is_favorite,
        public ?string $status,
        public bool $is_new,
        public ?string $latest_sent_at,
        public bool $is_disabled,
        public bool $is_pinned,
        public int $unread_count = 0,
        public int $read_count = 0,
        public int $total_count = 0,
        public int $engaged_count = 0,
        public ?string $source_type = null,
        public ?string $origin = null,
        public ?string $status_meta = null,
        // Included so the UI can distinguish "classified with no topic" from "not yet classified".
        public ?string $status_tagging = null,
        public ?string $topic = null,
        public ?string $purpose = null,
        public ?string $topic_label = null,
        public ?string $purpose_label = null,
        public array $setting = [],
        public bool $is_penalized = false,
        public ?string $watchlist_type = null,
        public array $metrics = [],
        public bool $has_new_since_visit = false
    ) {}

    public static function fromModel(Source $model, array $metrics = []): self
    {
        $userSetting = $model->relationLoaded('userSettings')
            ? $model->userSettings->first()
            : ($model->relationLoaded('userSettingForUser') ? $model->userSettingForUser : null);

        // 🛡️ Final Fallback: Only hit the DB if we are not in a collection/list context (to avoid N+1)
        if (! $userSetting && ! $model->relationLoaded('userSettings') && ! $model->relationLoaded('userSettingForUser')) {
            $userSetting = $model->userSettings()->where('user_id', auth()->id())->first();
        }

        return new self(
            id: $model->id,
            name: $userSetting?->custom_name ?? ($model->source_name ?? 'Unknown Source'),
            domain: $userSetting?->custom_domain ?? $model->primary_domain ?? 'No domain',
            slug: $model->slug ?? 'unknown',
            source_name: $model->source_name ?? 'Unknown Source',
            primary_domain: $model->primary_domain ?? 'No domain',
            custom_name: $userSetting?->custom_name,
            custom_domain: $userSetting?->custom_domain,
            avatar_url: $model->avatar_url,
            source_icon: $model->source_icon,
            is_favorite: (bool) ($userSetting?->is_favorite ?? false),
            status: $model->status ?? 'active',
            is_new: (bool) ($userSetting?->is_new ?? false),
            latest_sent_at: $model->last_email_sent,
            is_disabled: ($userSetting?->status === 'disabled'),
            is_pinned: (bool) ($userSetting?->is_pinned ?? false),
            unread_count: isset($metrics['unread_count']) ? (int) $metrics['unread_count'] : (int) ($model->unread_emails_count ?? 0),
            read_count: isset($metrics['read_count']) ? (int) $metrics['read_count'] : (int) ($model->read_emails_count ?? 0),
            total_count: isset($metrics['total_count']) ? (int) $metrics['total_count'] : (int) ($model->total_emails_count ?? 0),
            engaged_count: isset($metrics['engaged_count']) ? (int) $metrics['engaged_count'] : (int) ($model->engaged_emails_count ?? 0),
            source_type: $model->source_type?->value ?? (string) $model->source_type,
            origin: $model->origin?->value ?? (string) $model->origin,
            status_meta: $model->status_meta,
            status_tagging: $model->status_tagging,
            topic: $model->topic,
            purpose: $model->purpose,
            // Labels are read from config rather than persisted so display name changes apply globally.
            topic_label: $model->topic ? config("tagging.topics.{$model->topic}.label") : null,
            purpose_label: $model->purpose ? config("tagging.purposes.{$model->purpose}.label") : null,
            setting: [
                'custom_name' => $userSetting?->custom_name,
                'custom_domain' => $userSetting?->custom_domain,
                'status' => $userSetting?->status,
            ],
            is_penalized: (bool) (($userSetting?->intelligence_weight ?? 1.0) < 1.0),
            watchlist_type: $userSetting?->watchlist_type,
            metrics: $metrics,
            has_new_since_visit: self::hasNewSinceVisit($model, $userSetting),
        );
    }

    /**
     * Sidebar blue dot: true if a message arrived after the source page was last opened
     * (or since subscription if never opened), independent of total unread count.
     */
    private static function hasNewSinceVisit(Source $model, ?UserSourceSetting $userSetting): bool
    {
        $latest = $model->last_email_sent;
        $since = $userSetting?->last_viewed_at ?? $userSetting?->created_at;

        if (! $latest || ! $since) {
            return false;
        }

        return Carbon::parse($latest)->greaterThan($since);
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'domain' => $this->domain,
            'slug' => $this->slug,
            'source_name' => $this->source_name,
            'primary_domain' => $this->primary_domain,
            'custom_name' => $this->custom_name,
            'custom_domain' => $this->custom_domain,
            'avatar_url' => $this->avatar_url,
            'source_icon' => $this->source_icon,
            'is_favorite' => $this->is_favorite,
            'status' => $this->status,
            'is_new' => $this->is_new,
            'has_new_since_visit' => $this->has_new_since_visit,
            'latest_sent_at' => $this->latest_sent_at,
            'is_disabled' => $this->is_disabled,
            'is_pinned' => $this->is_pinned,
            'is_penalized' => $this->is_penalized,
            'unread_count' => $this->unread_count,
            'read_count' => $this->read_count,
            'total_count' => $this->total_count,
            'engaged_count' => $this->engaged_count,
            'source_type' => $this->source_type,
            'origin' => $this->origin,
            'status_meta' => $this->status_meta,
            'status_tagging' => $this->status_tagging,
            'topic' => $this->topic,
            'purpose' => $this->purpose,
            'topic_label' => $this->topic_label,
            'purpose_label' => $this->purpose_label,
            'setting' => $this->setting,
            'watchlist_type' => $this->watchlist_type,
            'metrics' => $this->metrics,
        ];
    }
}
