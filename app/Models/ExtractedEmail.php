<?php

namespace App\Models;

use App\Enums\EmailStatus;
use App\Enums\SourceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * Conceptually: FeedItem (stores emails and RSS items in a unified model).
 */
class ExtractedEmail extends Model
{
    use HasFactory, Searchable, SoftDeletes;

    protected $appends = ['source_name', 'formatted_date'];

    protected $fillable = [
        'source_type',
        'status',
        'processed_at',
        'raw_message',
        'error_message',
        'user_id',
        'message_id',
        'sender_name',
        'sender_email',
        'sent_at',
        'subject',
        'body',
        'thumbnail',
        'summary',
        'source_id',
        'source_status',
        'email_status',
        'read_at',
        'engaged_at',
        'is_archived',
        'public_id',
        'original_url',
    ];

    protected $casts = [
        'source_type' => \App\Enums\SourceType::class,
        'sent_at' => 'datetime',
        'processed_at' => 'datetime',
        'read_at' => 'datetime',
        'engaged_at' => 'datetime',
        'saved_at' => 'datetime',
        'deleted_at' => 'datetime',
        'source_status' => SourceStatus::class,
        'email_status' => EmailStatus::class,
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->public_id)) {
                $model->public_id = self::generateUniquePublicId();
            }
        });

        static::saved(fn () => \Illuminate\Support\Once::flush());
        static::deleted(fn () => \Illuminate\Support\Once::flush());
        static::restored(fn () => \Illuminate\Support\Once::flush());
    }

    public function getRouteKeyName()
    {
        return 'public_id';
    }

    public function searchableAs()
    {
        return 'extracted_emails';
    }

    protected function makeAllSearchableUsing($query)
    {
        return $query->withTrashed()->with('source');
    }

    public function toSearchableArray()
    {
        if (config('scout.driver') === 'database') {
            return [
                'sender_name' => $this->sender_name,
                'sender_email' => $this->sender_email,
                'subject' => $this->subject,
            ];
        }

        return [
            'id' => (string) $this->id,
            'user_id' => (string) $this->user_id,
            'source_id' => (int) $this->source_id,
            'sender_name' => $this->sender_name,
            'sender_email' => $this->sender_email,
            'subject' => $this->subject,
            'sent_at' => (int) ($this->sent_at?->timestamp ?? 0),
            'created_at' => (int) ($this->created_at?->timestamp ?? 0),
            'is_saved' => $this->saved_at !== null,
            'is_read' => $this->read_at !== null,
            'engaged_at' => (int) ($this->engaged_at?->timestamp ?? 0),
            'is_engaged' => $this->engaged_at !== null,
            '__soft_deleted' => (int) $this->trashed(),
        ];
    }

    public function scopeIsSaved(Builder $query)
    {
        return $query->whereNotNull('saved_at');
    }

    public function scopeIsNotSaved(Builder $query)
    {
        return $query->whereNull('saved_at');
    }

    public function scopeIsRead(Builder $query)
    {
        return $query->whereNotNull('read_at');
    }

    public function scopeIsUnread(Builder $query)
    {
        return $query->whereNull('read_at');
    }

    public function scopeIsGeneralUpdate(Builder $query)
    {
        return $query->whereNull('read_at')->whereNull('saved_at');
    }

    public static function generateUniquePublicId(): string
    {
        do {
            $publicId = strtoupper(Str::random(8));
        } while (self::where('public_id', $publicId)->exists());

        return $publicId;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    public function scopeRead($query)
    {
        return $query->whereNotNull('read_at');
    }

    public function scopeWithoutDeleted($query)
    {
        return $query->whereNull('deleted_at');
    }

    public function getSourceNameAttribute()
    {
        return $this->source?->source_name ?? '';
    }

    /**
     * Accessor: Human readable date for the viewer masthead.
     */
    public function getFormattedDateAttribute(): ?string
    {
        if (! $this->sent_at) {
            return null;
        }

        return $this->sent_at->diffInHours() < 24
            ? $this->sent_at->diffForHumans()
            : $this->sent_at->format('M j, H:i');
    }

    public function reminders()
    {
        return $this->hasMany(Reminder::class, 'email_id');
    }

    public function activeReminders()
    {
        return $this->hasMany(Reminder::class, 'email_id')
            ->where(function ($q) {
                $q->whereNull('remind_until')
                    ->orWhere('remind_until', '>=', now());
            });
    }
}
