<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Favorite extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'source_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForSource($query, $sourceId)
    {
        return $query->where('source_id', $sourceId);
    }

    public function scopeForUserAndSource($query, $userId, $sourceId)
    {
        return $query->where('user_id', $userId)->where('source_id', $sourceId);
    }

    public static function isFavorited($userId, $sourceId): bool
    {
        return static::forUserAndSource($userId, $sourceId)->exists();
    }

    public static function addFavorite($userId, $sourceId): bool
    {
        if (self::isFavorited($userId, $sourceId)) {
            return false;
        }

        return static::create([
            'user_id' => $userId,
            'source_id' => $sourceId,
        ]) !== null;
    }

    public static function removeFavorite($userId, $sourceId): bool
    {
        return static::forUserAndSource($userId, $sourceId)->delete() > 0;
    }

    public static function toggleFavorite($userId, $sourceId): array
    {
        $isFavorited = self::isFavorited($userId, $sourceId);

        if ($isFavorited) {
            $success = self::removeFavorite($userId, $sourceId);
            $action = 'removed';
        } else {
            $success = self::addFavorite($userId, $sourceId);
            $action = 'added';
        }

        return [
            'success' => $success,
            'action' => $action,
            'is_favorited' => $isFavorited ? false : $success,
        ];
    }
}
