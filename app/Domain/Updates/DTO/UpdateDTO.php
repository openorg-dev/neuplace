<?php

namespace App\Domain\Updates\DTO;

use App\Domain\Sources\DTO\SourceDTO;
use App\Models\ExtractedEmail;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;

class UpdateDTO implements Arrayable
{
    public function __construct(
        public int $id,
        public string $public_id,
        public string $subject,
        public ?string $sender_name,
        public ?string $sender_email,
        public ?Carbon $sent_at,
        public ?string $read_at,
        public ?string $engaged_at,
        public ?string $saved_at,
        public ?string $deleted_at,
        public string $source_type,
        public int $source_id,
        public SourceDTO $source,
        public float $intelligence_score,
        public ?string $label = null, // important | spiking | worth_reading | null
        public array $meta = [],
        public ?string $formatted_date = null,
        public ?string $youtube_video_id = null
    ) {}

    public static function fromModel(
        ExtractedEmail $model,
        ?string $label = null,
        string $tz = 'UTC',
        bool $stripEmojis = false
    ): self {
        $subject = $model->subject;
        if ($stripEmojis) {
            $subject = self::stripEmojis($subject);
        }

        return new self(
            id: $model->id,
            public_id: $model->public_id,
            subject: $subject,
            sender_name: $model->sender_name,
            sender_email: $model->sender_email,
            sent_at: $model->sent_at?->timezone($tz),
            read_at: $model->read_at?->timezone($tz)->toIso8601String(),
            engaged_at: $model->engaged_at?->timezone($tz)->toIso8601String(),
            saved_at: $model->saved_at?->timezone($tz)->toIso8601String(),
            deleted_at: $model->deleted_at?->timezone($tz)->toIso8601String(),
            source_type: $model->source_type->value ?? 'email',
            source_id: $model->source_id,
            source: SourceDTO::fromModel($model->source),
            intelligence_score: (float) ($model->intelligence_score ?? 0),
            label: $label,
            meta: [
                'has_spike' => $model->has_spike ?? false,
            ],
            formatted_date: self::formatSentAt($model->sent_at?->timezone($tz)),
            youtube_video_id: self::extractYoutubeVideoId($model->original_url)
        );
    }

    /**
     * 🧼 Strips Unicode emojis, symbols, and pictographs from the given text.
     */
    public static function stripEmojis(string $text): string
    {
        // Comprehensive regex for Unicode Emoticons, Symbols, Pictographs, Dingbats, Flags, Arrows, and Arrows Supplemental.
        $pattern = '/(?:'.
          '[\x{1F600}-\x{1F64F}]|'. // Emoticons
          '[\x{1F300}-\x{1F5FF}]|'. // Miscellaneous Symbols and Pictographs
          '[\x{1F680}-\x{1F6FF}]|'. // Transport and Map Symbols
          '[\x{2600}-\x{26FF}]|'.   // Miscellaneous Symbols
          '[\x{2700}-\x{27BF}]|'.   // Dingbats
          '[\x{1F900}-\x{1F9FF}]|'. // Supplemental Symbols and Pictographs
          '[\x{1F1E6}-\x{1F1FF}]|'. // Flags (Regional Indicator Symbols)
          '[\x{1F191}-\x{1F251}]|'. // Enclosed Alphanumeric Symbols
          '[\x{1F004}]|[\x{1F0CF}]|'. // Mahjong & Joker
          '[\x{1FA00}-\x{1FAFF}]|'. // Symbols and Pictographs Extended-A
          '[\x{2190}-\x{21FF}]|'.   // Arrows
          '[\x{2300}-\x{23FF}]|'.   // Miscellaneous Technical
          '[\x{2900}-\x{297F}]|'.   // Supplemental Arrows-A/B
          '[\x{2B00}-\x{2BFF}]|'.    // Miscellaneous Symbols and Arrows
          '[\x{FE0E}\x{FE0F}]'.      // Variation Selectors (VS15 and VS16)
          ')/u';

        $cleaned = preg_replace($pattern, '', $text);

        // Remove double/extra spaces created by stripping and trim the output
        return trim(preg_replace('/\s+/', ' ', $cleaned));
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'subject' => $this->subject,
            'sender_name' => $this->sender_name,
            'sender_email' => $this->sender_email,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'read_at' => $this->read_at,
            'engaged_at' => $this->engaged_at,
            'saved_at' => $this->saved_at,
            'deleted_at' => $this->deleted_at,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source' => $this->source->toArray(),
            'intelligence_score' => $this->intelligence_score,
            'label' => $this->label,
            'is_saved' => $this->saved_at !== null,
            'type' => 'update',
            'meta' => $this->meta,
            'formatted_date' => $this->formatted_date,
            'youtube_video_id' => $this->youtube_video_id,
        ];
    }

    public static function formatSentAt($sentAt): ?string
    {
        if (! $sentAt) {
            return null;
        }

        $ts = $sentAt instanceof \Illuminate\Support\Carbon ? $sentAt : \Illuminate\Support\Carbon::parse($sentAt);

        return $ts->diffForHumans();
    }

    /**
     * Returns a minimized version of the update for Livewire state optimization.
     */
    public function toLeanArray(): array
    {
        $source = $this->source->toArray();

        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'subject' => $this->subject,
            'sender_name' => $this->sender_name,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'read_at' => $this->read_at,
            'engaged_at' => $this->engaged_at,
            'saved_at' => $this->saved_at,
            'deleted_at' => $this->deleted_at,
            'source_type' => $this->source_type,
            'source' => [
                'id' => $source['id'],
                'name' => $source['name'],
                'slug' => $source['slug'],
                'domain' => $source['domain'],
                'primary_domain' => $source['primary_domain'],
                'origin' => $source['origin'] ?? null,
                'topic' => $source['topic'] ?? null,
                'purpose' => $source['purpose'] ?? null,
                'status_tagging' => $source['status_tagging'] ?? null,
                'setting' => $source['setting'],
                'source_icon' => $source['source_icon'] ?? null,
                'avatar_url' => $source['avatar_url'] ?? null,
                'is_favorite' => $source['is_favorite'] ?? false,
                'is_disabled' => $source['is_disabled'] ?? false,
                'watchlist_type' => $source['watchlist_type'] ?? null,
                'unread_count' => $source['unread_count'] ?? 0,
                'total_count' => $source['total_count'] ?? 0,
            ],
            'type' => 'update',
            'formatted_date' => $this->formatted_date,
            'youtube_video_id' => $this->youtube_video_id,
        ];
    }

    public static function extractYoutubeVideoId(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $segment = ltrim($path, '/');
            $id = explode('/', $segment)[0] ?? '';

            return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? $id : null;
        }

        if (! in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            return null;
        }

        if ($path === '/watch' || $path === '/watch/') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $id = $query['v'] ?? null;

            return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? $id : null;
        }

        if (preg_match('#^/(?:shorts|embed|live)/([A-Za-z0-9_-]{11})(?:/|$)#', $path, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
