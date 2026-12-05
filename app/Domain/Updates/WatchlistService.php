<?php

declare(strict_types=1);

namespace App\Domain\Updates;

use App\Cache\WatchlistCache;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\ExtractedEmail;
use App\Models\User;

class WatchlistService
{
    public function __construct(
        private SpotlightEngine $spotlightEngine,
        private BurstGrouper $burstGrouper,
    ) {}

    /**
     * Current items (unread or read within the last 5 minutes) from the user's Watchlist sources.
     * Independent of the Spotlight snapshot; short-lived cache is invalidated on sync/read/setting events.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getItems(int $userId): array
    {
        return WatchlistCache::remember($userId, function () use ($userId) {
            $alertSourceIds = $this->spotlightEngine->getWatchlistSourceIds($userId);

            if ($alertSourceIds === []) {
                return [];
            }

            $mutedIds = $this->spotlightEngine->getDisabledIds($userId);
            if ($mutedIds !== []) {
                $alertSourceIds = array_values(array_diff($alertSourceIds, $mutedIds));
            }

            if ($alertSourceIds === []) {
                return [];
            }

            $expiryHours = (int) config('spotlight.alerts.expiry_hours', 24);

            $candidates = ExtractedEmail::query()
                ->with([
                    'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                        ->whereNull('deleted_at'),
                ])
                ->where('user_id', $userId)
                ->whereIn('source_id', $alertSourceIds)
                ->whereNull('deleted_at')
                ->where(function ($q) {
                    $q->whereNull('read_at')
                        ->orWhere('read_at', '>=', now()->subMinutes(5));
                })
                ->where('sent_at', '>=', now()->subHours($expiryHours))
                ->orderBy('sent_at', 'desc')
                ->get();

            if ($candidates->isEmpty()) {
                return [];
            }

            $user = (auth()->id() === $userId ? auth()->user() : null) ?? User::find($userId);
            $tz = $user?->timezone ?? 'UTC';
            $stripEmojis = (bool) ($user?->preferences['appearance']['strip_emojis'] ?? false);

            $dtos = $candidates->map(fn ($item) => UpdateDTO::fromModel($item, 'alert', $tz, $stripEmojis)->toArray());

            return $this->burstGrouper->process($dtos)->values()->toArray();
        });
    }

    public function clearCache(int $userId): void
    {
        WatchlistCache::invalidate($userId);
    }
}
