<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserSourceSetting extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['user_id', 'source_id', 'status', 'is_pinned', 'custom_name', 'custom_domain', 'is_favorite', 'intelligence_weight', 'watchlist_type', 'last_viewed_at'];

    protected $casts = [
        'is_pinned' => 'boolean',
        'is_favorite' => 'boolean',
        'last_viewed_at' => 'datetime',
    ];

    protected $appends = ['is_disabled', 'is_active', 'is_inactive', 'is_deleted', 'is_new'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function getIsInactiveAttribute(): bool
    {
        return $this->status === 'inactive';
    }

    public function getIsDisabledAttribute(): bool
    {
        return $this->status === 'disabled';
    }

    public function getIsActiveAttribute(): bool
    {
        return $this->status === 'active';
    }

    public function getIsDeletedAttribute(): bool
    {
        return $this->status === 'deleted';
    }

    public function getIsNewAttribute(): bool
    {
        if (! $this->created_at) {
            return false;
        }

        return Carbon::parse($this->created_at)->isAfter(now()->subDays(2));
    }

    public function togglePin(): bool
    {
        return $this->update(['is_pinned' => ! $this->is_pinned]);
    }

    public function toggleDisable(): bool
    {
        $newStatus = $this->is_disabled ? 'active' : 'disabled';

        return $this->update(['status' => $newStatus]);
    }

    public function scopePinned($query)
    {
        return $query->where('is_pinned', true);
    }

    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    public function scopeFavorites($query)
    {
        return $query->where('is_favorite', true);
    }

    public function scopeDisabled($query)
    {
        return $query->where('status', 'disabled');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
