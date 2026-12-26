<?php

namespace App\Models;

use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class UserNotification extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'message',
        'meta',
        'action_text',
        'action_url',
        'action_params',
        'is_dismissible',
        'display_mode',
        'dedup_key',
        'expires_at',
        'seen_at',
        'read_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'action_params' => 'array',
        'is_dismissible' => 'boolean',
        'expires_at' => 'datetime',
        'seen_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    /**
     * Relationship to User
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope for active (not read and not expired) notifications
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('read_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Scope for unread notifications (legacy/general use)
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * Scope for unseen badge count (active, not read, not seen)
     */
    public function scopeUnseenBadge(Builder $query): Builder
    {
        return $this->scopeActive($query)->whereNull('seen_at');
    }

    /**
     * Scope for toasts
     */
    public function scopeToasts(Builder $query): Builder
    {
        return $query->where('display_mode', 'toast');
    }

    /**
     * Scope for alerts (inline banners)
     */
    public function scopeAlerts(Builder $query): Builder
    {
        return $query->where('display_mode', 'alert');
    }

    /**
     * Scope for notices (top-right fixed messages)
     */
    public function scopeNotices(Builder $query): Builder
    {
        return $query->where('display_mode', 'notice');
    }

    /**
     * Mark as read
     */
    public function markAsRead(): bool
    {
        return $this->update(['read_at' => now()]);
    }

    /**
     * Resolve action_url as a route or fallback to plain URL
     */
    public function getResolvedActionUrlAttribute(): ?string
    {
        if (! $this->action_url) {
            return null;
        }

        if (Route::has($this->action_url)) {
            return route($this->action_url, $this->action_params ?? $this->meta ?? []);
        }

        return $this->action_url;
    }

    /**
     * Get the state part of the notification type (e.g., 'completed' from 'source.favorite.completed')
     */
    public function getStateAttribute(): string
    {
        return Str::afterLast($this->type, '.');
    }

    /**
     * Scope for completed notifications
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('type', 'like', '%.completed');
    }

    /**
     * Scope for failed notifications
     */
    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('type', 'like', '%.failed');
    }

    /**
     * Scope for rate limited notifications
     */
    public function scopeRateLimited(Builder $query): Builder
    {
        return $query->where('type', 'like', '%.rate_limited');
    }

    /**
     * Resolve UI mapping (style and icon) based on type
     */
    public function getUiConfigAttribute(): array
    {
        return (new NotificationService)->resolveUiConfig($this->type);
    }
}
