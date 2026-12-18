<?php

namespace App\Contracts;

use App\Domain\Updates\DTO\UpdateOptions;
use Illuminate\Database\Eloquent\Builder;

interface UpdateQueryService
{
    /**
     * Entry point for all update queries
     */
    public function forMode(int $userId, string $mode, UpdateOptions $options): Builder;

    /**
     * Base query for the main user feed (Updates)
     */
    public function queryForUpdates(int $userId): Builder;

    /**
     * Base query for saved updates
     */
    public function queryForSaved(int $userId): Builder;

    /**
     * Base query for recently read updates
     */
    public function queryForRecentlyRead(int $userId): Builder;

    /**
     * Base query for trashed updates
     */
    public function queryForTrash(int $userId): Builder;

    /**
     * Permanent delete all trashed updates for user
     */
    public function emptyTrash(int $userId): int;

    /**
     * Updates from today
     */
    public function today(int $userId, string $mode = 'updates', string $timestampField = 'sent_at', ?string $sourceType = null): Builder;

    /**
     * Updates older than today
     */
    public function older(int $userId, string $mode = 'updates', string $timestampField = 'sent_at', ?string $sourceType = null): Builder;

    /**
     * Total unread count for a user, including disabled sources (it matches the Updates list).
     */
    public function getUnreadCount(int $userId): int;

    /**
     * Unread count that still excludes disabled sources. Only Spotlight's card limit uses it,
     * because Spotlight keeps leaving disabled sources out.
     */
    public function getSpotlightUnreadCount(int $userId): int;

    /**
     * Weekly unread count delta (now minus 7 days ago), or null if no data older than 7 days.
     */
    public function getUnreadWeeklyDelta(int $userId): ?int;
}
