<?php

namespace App\Domain\Updates;

use App\Cache\SpotlightSettingsCache;
use App\Cache\SpotlightSnapshotCache;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\ExtractedEmail;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;

class SpotlightEngine
{
    public function __construct(
        protected UpdateScorer $scorer,
        protected BurstGrouper $burstGrouper
    ) {}

    public function getDynamicLimit(int $unreadCount): int
    {
        $thresholds = config('spotlight.limits.thresholds', [
            14 => 0,
            30 => 2,
            50 => 3,
        ]);

        $limit = config('spotlight.limits.default', 4);

        // Find the lowest matching threshold
        foreach ($thresholds as $maxUnread => $outputLimit) {
            if ($unreadCount <= $maxUnread) {
                return $outputLimit;
            }
        }

        return $limit;
    }

    public function getDisabledIds(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->where('status', 'disabled')
                ->pluck('source_id')
                ->toArray();
        }, 'muted');
    }

    public function getWatchlistSourceIds(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->whereNotNull('watchlist_type')
                ->pluck('source_id')
                ->toArray();
        }, 'watchlist');
    }

    public function getPenalizedIds(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->where('intelligence_weight', '<', 1.0)
                ->pluck('source_id')
                ->toArray();
        }, 'penalized');
    }

    protected function getExcludedSourceIds(int $userId): array
    {
        $mutedIds = $this->getDisabledIds($userId);
        $alertIds = $this->getWatchlistSourceIds($userId);
        $penalizedIds = $this->getPenalizedIds($userId);

        return array_values(array_unique(array_merge($mutedIds, $alertIds, $penalizedIds)));
    }

    protected function getIntelligenceWeights(int $userId): array
    {
        return SpotlightSettingsCache::remember($userId, function () use ($userId) {
            return UserSourceSetting::where('user_id', $userId)
                ->pluck('intelligence_weight', 'source_id')
                ->toArray();
        }, 'weights');
    }

    protected function getActivePulseSourceIds(int $userId): array
    {
        return \App\Models\PulseEvent::where('user_id', $userId)
            ->where('status', '!=', 'expired')
            ->whereNull('acted_at')
            ->whereNull('dismissed_at')
            ->whereNotNull('source_id')
            ->pluck('source_id')
            ->toArray();
    }

    /**
     * Keep only the cards that are on screen, so cards held back by the dynamic
     * limit do not surface later once the visible ones are cleared.
     */
    public function trimSnapshot(int $userId, int $limit): void
    {
        $snap = SpotlightSnapshotCache::get($userId);
        if (! $snap || $limit < 1 || count($snap['items'] ?? []) <= $limit) {
            return;
        }

        $snap['seen_ids'] = array_values(array_unique(array_merge($snap['seen_ids'] ?? [], $snap['ids'] ?? [])));
        $snap['items'] = array_values(array_slice($snap['items'], 0, $limit));
        $snap['ids'] = collect($snap['items'])
            ->flatMap(fn ($i) => ($i['type'] ?? 'single') === 'burst' ? collect($i['items'] ?? [])->pluck('id') : [$i['id']])
            ->values()
            ->toArray();
        if (isset($snap['initial_count'])) {
            $snap['initial_count'] = min((int) $snap['initial_count'], $limit);
        }

        SpotlightSnapshotCache::put($userId, $snap);
    }

    public static function clearCache(int $userId): void
    {
        SpotlightSnapshotCache::invalidate($userId);
        SpotlightSettingsCache::invalidate($userId);
    }

    /**
     * Top-level method for the Spotlight section.
     *
     * Read cards stay in the snapshot (dimmed by the UI) unless $pruneRead is set, which
     * callers do only on page entry. Deleted, trashed and excluded items always leave.
     */
    public function spotlight(int $userId, bool $pruneRead = true): array
    {
        $snap = SpotlightSnapshotCache::get($userId);

        // 1. Get snapshot and check for new items since generation
        if ($snap) {
            $lastGenerated = \Illuminate\Support\Carbon::parse($snap['generated_at']);

            // 🛡️ Fail-safe: Re-filter existing snapshot against current muted/watchlist/penalized settings and bulk-read items
            $excludedIds = $this->getExcludedSourceIds($userId);
            $pulseSourceIds = $this->getActivePulseSourceIds($userId);

            $pendingIds = collect($snap['pending_items'] ?? [])->pluck('id')->all();
            $allTrackedIds = array_values(array_unique(array_merge($snap['ids'] ?? [], $pendingIds)));
            $readIds = ! empty($allTrackedIds)
                ? ExtractedEmail::query()
                    ->whereIn('id', $allTrackedIds)
                    ->whereNotNull('read_at')
                    ->when(! empty($pulseSourceIds), fn ($q) => $q->whereNotIn('source_id', $pulseSourceIds))
                    ->pluck('id')
                    ->all()
                : [];

            // Items deleted or moved to Trash since the snapshot was taken leave it too.
            $goneIds = [];
            if (! empty($allTrackedIds)) {
                $liveIds = ExtractedEmail::query()->whereIn('id', $allTrackedIds)->pluck('id')->map(fn ($id) => (string) $id)->all();
                $goneIds = array_values(array_diff(array_map('strval', $allTrackedIds), $liveIds));
                $readIds = array_values(array_unique(array_merge($readIds, $goneIds)));
            }

            // Deleted and trashed items always leave; read ones leave the list only when asked.
            $itemRemoveIds = $pruneRead ? $readIds : $goneIds;

            $snapshotDirty = false;
            if (! empty($excludedIds) || ! empty($readIds)) {
                $cleanedItems = collect($snap['items'] ?? [])->map(function ($item) use ($excludedIds, $itemRemoveIds) {
                    if (($item['type'] ?? '') === 'burst') {
                        $item['items'] = collect($item['items'] ?? [])
                            ->filter(function ($sub) use ($excludedIds, $itemRemoveIds) {
                                $subSourceId = $sub['source_id'] ?? ($sub['source']['id'] ?? null);
                                if ($subSourceId && in_array($subSourceId, $excludedIds)) {
                                    return false;
                                }

                                return ! in_array($sub['id'] ?? null, $itemRemoveIds);
                            })
                            ->values()
                            ->toArray();
                        $item['count'] = count($item['items']);
                        $item['unread_count'] = collect($item['items'])->filter(fn ($i) => empty($i['read_at']))->count();
                    }

                    return $item;
                })->filter(function ($item) use ($excludedIds, $itemRemoveIds) {
                    if (($item['type'] ?? '') === 'burst') {
                        return $item['count'] > 0;
                    }
                    $itemSourceId = $item['source_id'] ?? ($item['source']['id'] ?? null);
                    if ($itemSourceId && in_array($itemSourceId, $excludedIds)) {
                        return false;
                    }

                    return ! in_array($item['id'] ?? null, $itemRemoveIds);
                })->values()->toArray();

                if ($cleanedItems !== ($snap['items'] ?? [])) {
                    $snap['items'] = $cleanedItems;
                    $snap['ids'] = collect($cleanedItems)
                        ->flatMap(fn ($i) => ($i['type'] ?? 'single') === 'burst' ? collect($i['items'])->pluck('id') : [$i['id']])
                        ->values()
                        ->toArray();
                    $snapshotDirty = true;
                }

                $existingPending = $snap['pending_items'] ?? [];
                if (! empty($existingPending)) {
                    $prunedPending = collect($existingPending)
                        ->filter(function ($item) use ($excludedIds, $readIds) {
                            $itemSourceId = $item['source_id'] ?? ($item['source']['id'] ?? null);
                            if ($itemSourceId && in_array($itemSourceId, $excludedIds)) {
                                return false;
                            }

                            return ! in_array($item['id'] ?? null, $readIds);
                        })
                        ->values()
                        ->toArray();

                    if ($prunedPending !== $existingPending) {
                        $snap['pending_items'] = $prunedPending;
                        $snap['pending_count'] = count($prunedPending);
                        $snapshotDirty = true;
                    }
                }

                if ($snapshotDirty) {
                    SpotlightSnapshotCache::put($userId, $snap);
                }
            }

            // Check for candidates that crossed the 24h threshold since last generation
            $newCandidates = ExtractedEmail::query()
                ->with([
                    'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                        ->whereNull('deleted_at'),
                ])
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->whereNull('deleted_at')
                ->where('sent_at', '<=', now()->subHours(24))
                ->where('sent_at', '>', $lastGenerated->copy()->subHours(24))
                ->where('sent_at', '>=', now()->subDays(30))
                ->when(! empty($excludedIds), fn ($q) => $q->whereNotIn('source_id', $excludedIds))
                ->limit(10)
                ->get();

            if ($newCandidates->isEmpty()) {
                return $snap;
            }

            // Score new candidates
            $weights = $this->getIntelligenceWeights($userId);
            $injected = [];

            $sfSourceIds = $newCandidates->pluck('source_id')->unique()->filter()->toArray();
            $user = (auth()->id() === $userId ? auth()->user() : null) ?? \App\Models\User::find($userId);
            $userAgeDays = $user ? (int) now()->diffInDays($user->created_at) : 30;

            $sfSourceMetas = \App\Models\Source::query()
                ->whereIn('id', $sfSourceIds)
                ->withEngagementCounts($userId)
                ->withUserSettings($userId)
                ->get()
                ->keyBy('id');

            foreach ($newCandidates as $item) {
                // Check if already in snapshot (guards against race conditions)
                if (in_array($item->id, $snap['ids']) || in_array($item->id, $snap['seen_ids'] ?? [])) {
                    continue;
                }

                $source = $sfSourceMetas->get($item->source_id);
                $totalCount = (int) ($source?->total_emails_count ?? 0);
                $readCount = (int) ($source?->read_emails_count ?? 0);
                $isFavorite = (bool) ($source?->userSettings->first()?->is_favorite ?? false);

                $readRate = $totalCount > 0 ? ($readCount / $totalCount) : 0;
                $volumeFactor = min(1.0, log10(max(1, $totalCount)) / 2.5);
                $baseEngagement = ($readRate * 0.7 + $volumeFactor * 0.3) * 100;
                $affinityBoost = $isFavorite ? (100 - $baseEngagement) * 0.25 : 0;

                $scoreData = $this->scorer->score($item, [
                    'base_engagement' => $baseEngagement,
                    'affinity_boost' => $affinityBoost,
                    'total_count' => $totalCount,
                    'user_age_days' => $userAgeDays,
                ]);

                $onboardingDelay = config('spotlight.guardrails.onboarding_delay_hours', 24);
                // Exclude items from sources < X hours old from Spotlight
                if (isset($scoreData['source_age_hours']) && $scoreData['source_age_hours'] < $onboardingDelay) {
                    continue;
                }

                $sourceWeight = $weights[$item->source_id] ?? 1.0;
                $finalScore = $scoreData['ranking'] * $sourceWeight;

                $item->intelligence_score = $finalScore;
                $item->label_score = $scoreData['label'];

                $label = $this->resolveLabel($item, $userAgeDays);
                if ($label !== null) {
                    $userForDto = \Illuminate\Support\Facades\Auth::user();
                    $tz = $userForDto?->timezone ?? 'UTC';
                    $stripEmojis = $userForDto?->preferences['appearance']['strip_emojis'] ?? false;
                    $injected[] = UpdateDTO::fromModel($item, $label, $tz, $stripEmojis)->toArray();
                    $snap['ids'][] = $item->id;
                }
            }

            if (! empty($injected)) {
                $existingPending = collect($snap['pending_items'] ?? []);
                $existingPendingIds = $existingPending->pluck('id')->all();
                $mergedPending = $existingPending
                    ->concat(collect($injected)->reject(fn ($item) => in_array($item['id'], $existingPendingIds)))
                    ->values()
                    ->toArray();

                $snap['pending_items'] = $mergedPending;
                $snap['pending_count'] = count($mergedPending);
                SpotlightSnapshotCache::put($userId, $snap);
            }

            return $snap;
        }

        // Atomic Lock: only one process can generate at a time
        $lock = Cache::lock("user_{$userId}_spotlight_generating", 10);
        if ($lock->get()) {
            try {
                // Double-check: another process may have written while waiting for the lock
                $snap = SpotlightSnapshotCache::get($userId);
                if ($snap) {
                    return $snap;
                }

                return $this->generateInitialSpotlight($userId);
            } finally {
                $lock->release();
            }
        }

        // Lock not acquired: another process is generating, return empty so UI shows skeleton
        return ['items' => [], 'ids' => [], 'initial_count' => 0, 'generated_at' => now()->toIso8601String()];
    }

    protected function generateInitialSpotlight(int $userId): array
    {
        // 2. Initial Generation (if no snapshot exists)
        // [v3.8] STATEFUL PERSISTENCE: Get IDs of sources that have active Pulse events
        $pulseSourceIds = $this->getActivePulseSourceIds($userId);

        $excludedIds = $this->getExcludedSourceIds($userId);

        $candidates = ExtractedEmail::query()
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $userId)
            ->whereHas('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->whereNull('deleted_at');
            })
            ->whereNull('deleted_at')
            ->where('sent_at', '<=', now()->subHours(24))
            ->where('sent_at', '>=', now()->subDays(30))
            ->where(function ($q) use ($pulseSourceIds) {
                $q->whereNull('read_at')
                    ->orWhereIn('source_id', $pulseSourceIds);
            })
            ->when(! empty($excludedIds), fn ($q) => $q->whereNotIn('source_id', $excludedIds))
            ->orderBy('sent_at', 'desc')
            ->limit(100)
            ->get();

        if ($candidates->isEmpty()) {
            $empty = ['items' => [], 'ids' => [], 'initial_count' => 0, 'generated_at' => now()->toIso8601String()];
            SpotlightSnapshotCache::put($userId, $empty);

            return $empty;
        }

        $weights = $this->getIntelligenceWeights($userId);

        $sourceIds = $candidates->pluck('source_id')->unique()->filter()->toArray();
        $user = (auth()->id() === $userId ? auth()->user() : null) ?? \App\Models\User::find($userId);
        $userAgeDays = $user ? (int) now()->diffInDays($user->created_at) : 30;

        $sourceMetas = \App\Models\Source::query()
            ->whereIn('id', $sourceIds)
            ->withEngagementCounts($userId)
            ->withUserSettings($userId)
            ->get()
            ->keyBy('id');

        $scoredItems = $candidates->map(function ($item) use ($weights, $sourceMetas, $userAgeDays) {
            $source = $sourceMetas->get($item->source_id);
            $totalCount = (int) ($source?->total_emails_count ?? 0);
            $readCount = (int) ($source?->read_emails_count ?? 0);
            $isFavorite = (bool) ($source?->userSettings->first()?->is_favorite ?? false);

            $readRate = $totalCount > 0 ? ($readCount / $totalCount) : 0;
            $volumeFactor = min(1.0, log10(max(1, $totalCount)) / 2.5);
            $baseEngagement = ($readRate * 0.7 + $volumeFactor * 0.3) * 100;
            $affinityBoost = $isFavorite ? (100 - $baseEngagement) * 0.25 : 0;

            $scoreData = $this->scorer->score($item, [
                'base_engagement' => $baseEngagement,
                'affinity_boost' => $affinityBoost,
                'total_count' => $totalCount,
                'user_age_days' => $userAgeDays,
            ]);
            $finalScore = $scoreData['ranking'] * ($weights[$item->source_id] ?? 1.0);

            $item->intelligence_score = $finalScore;
            $item->label_score = $scoreData['label'];
            $item->source_age_hours = $scoreData['source_age_hours'] ?? 720;

            return $item;
        })->filter(function ($item) {
            $onboardingDelay = config('spotlight.guardrails.onboarding_delay_hours', 24);
            // Exclude items from sources < Xh old from Spotlight
            if (isset($item->source_age_hours) && $item->source_age_hours < $onboardingDelay) {
                return false;
            }

            return true;
        });

        // 🚀 Diversity Rule: Max X items per source in the processing pool
        $diversityLimit = config('spotlight.guardrails.diversity_max_per_source', 3);
        $pool = $scoredItems->sortByDesc('intelligence_score')
            ->filter(fn ($item) => $this->resolveLabel($item, $userAgeDays) !== null) // 🛡️ Strict Label Gatekeeper
            ->groupBy('source_id')
            ->flatMap(fn ($sourceItems) => $sourceItems->take($diversityLimit))
            ->sortByDesc('intelligence_score');

        // 🎯 Standardization: Process bursts FIRST, then TAKE 4 VISUAL UNITS
        $userForDto = \Illuminate\Support\Facades\Auth::user();
        $tz = $userForDto?->timezone ?? 'UTC';
        $stripEmojis = $userForDto?->preferences['appearance']['strip_emojis'] ?? false;

        $allProcessed = $this->burstGrouper->process(
            $pool->map(fn ($item) => UpdateDTO::fromModel($item, $this->resolveLabel($item, $userAgeDays), $tz, $stripEmojis)->toArray())
        );

        $defaultLimit = config('spotlight.limits.default', 4);
        $spotlightItems = $allProcessed->take($defaultLimit)->values();

        $result = [
            'items' => $spotlightItems->toArray(),
            'ids' => $spotlightItems->flatMap(fn ($i) => ($i['type'] ?? 'single') === 'burst' ? collect($i['items'])->pluck('id') : [$i['id']])->toArray(),
            'initial_count' => $spotlightItems->count(),
            'generated_at' => now()->toIso8601String(),
        ];

        SpotlightSnapshotCache::put($userId, $result);

        return $result;
    }

    /**
     * 🧠 Update a single item in the spotlight cache without purging the entire list.
     * Used for real-time 'read' status synchronization.
     */
    public function updateItemInCache(int $userId, int $itemId, array $data): void
    {
        $snap = SpotlightSnapshotCache::get($userId);

        if (! $snap) {
            return;
        }

        $changed = false;
        $items = $snap['items'] ?? [];

        foreach ($items as $idx => $item) {
            // Case A: Single item
            $type = $item['type'] ?? 'update';
            if (($type === 'single' || $type === 'update') && (string) ($item['id'] ?? '') === (string) $itemId) {
                $items[$idx] = array_merge($item, $data);
                $changed = true;
                break;
            }

            // Case B: Burst item (grouped)
            if (($item['type'] ?? '') === 'burst') {
                foreach ($item['items'] as $subIdx => $subItem) {
                    if ((string) ($subItem['id'] ?? '') === (string) $itemId) {
                        $items[$idx]['items'][$subIdx] = array_merge($subItem, $data);

                        // 🧠 Sync unread_count for the Burst grid card
                        if (array_key_exists('read_at', $data)) {
                            $items[$idx]['unread_count'] = collect($items[$idx]['items'])->filter(fn ($i) => empty($i['read_at']))->count();
                        }

                        $changed = true;
                        break 2;
                    }
                }
            }
        }

        if ($changed) {
            $snap['items'] = $items;

            SpotlightSnapshotCache::put($userId, $snap);
        }
    }

    public function removeItemFromCache(int $userId, int $itemId): void
    {
        $snap = SpotlightSnapshotCache::get($userId);

        if (! $snap || empty($snap['items'])) {
            return;
        }

        $snap['items'] = collect($snap['items'])->map(function ($item) use ($itemId) {
            if (($item['type'] ?? '') === 'burst') {
                $item['items'] = collect($item['items'] ?? [])
                    ->filter(fn ($sub) => ($sub['id'] ?? null) != $itemId)
                    ->values()->toArray();
                $item['count'] = count($item['items']);
            }

            return $item;
        })->filter(function ($item) use ($itemId) {
            if (($item['type'] ?? '') === 'burst') {
                return $item['count'] > 0;
            }

            return ($item['id'] ?? null) != $itemId;
        })->values()->toArray();

        $snap['ids'] = array_values(array_filter($snap['ids'] ?? [], fn ($id) => $id != $itemId));

        SpotlightSnapshotCache::put($userId, $snap);
    }

    public function removeSourceFromCache(int $userId, int $sourceId): void
    {
        $snap = SpotlightSnapshotCache::get($userId);

        if (! $snap || empty($snap['items'])) {
            return;
        }

        $snap['items'] = collect($snap['items'])->map(function ($item) use ($sourceId) {
            if (($item['type'] ?? '') === 'burst') {
                $item['items'] = collect($item['items'] ?? [])
                    ->filter(fn ($sub) => ($sub['source_id'] ?? null) != $sourceId)
                    ->values()->toArray();
                $item['count'] = count($item['items']);
            }

            return $item;
        })->filter(function ($item) use ($sourceId) {
            if (($item['type'] ?? '') === 'burst') {
                return $item['count'] > 0;
            }

            return ($item['source_id'] ?? null) != $sourceId;
        })->values()->toArray();

        SpotlightSnapshotCache::put($userId, $snap);
    }

    protected function resolveLabel($item, int $userAgeDays = 365): ?string
    {
        $score = $item->label_score;

        $earlyUserDays = config('spotlight.scoring.thresholds.early_user_days', 30);
        $isEarlyUser = $userAgeDays < $earlyUserDays;

        $importantThreshold = $isEarlyUser
            ? config('spotlight.scoring.thresholds.important_early', 55)
            : config('spotlight.scoring.thresholds.important', 70);

        $worthReadingThreshold = $isEarlyUser
            ? config('spotlight.scoring.thresholds.worth_reading_early', 35)
            : config('spotlight.scoring.thresholds.worth_reading', 65);

        if ($score >= $importantThreshold) {
            return 'important';
        }
        if ($score >= $worthReadingThreshold) {
            return 'worth_reading';
        }

        return null;
    }

    /**
     * Ids among the given ones that the user has read (sources with an active Pulse card stay).
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, int|string>
     */
    public function readTrackedIds(int $userId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $pulseSourceIds = $this->getActivePulseSourceIds($userId);

        return ExtractedEmail::query()
            ->whereIn('id', $ids)
            ->whereNotNull('read_at')
            ->when(! empty($pulseSourceIds), fn ($q) => $q->whereNotIn('source_id', $pulseSourceIds))
            ->pluck('id')
            ->all();
    }

    public function applyPendingItems(int $userId): void
    {
        $snap = SpotlightSnapshotCache::get($userId);

        if ($snap && ! empty($snap['pending_items'])) {
            $flatExisting = collect($snap['items'])->flatMap(function ($item) {
                return (data_get($item, 'type') === 'burst')
                    ? (data_get($item, 'items') ?? [])
                    : [$item];
            })->toArray();

            // Read cards leave at the swap and must not take a slot from a new item.
            $readIds = $this->readTrackedIds(
                $userId,
                collect(array_merge($flatExisting, $snap['pending_items']))->pluck('id')->filter()->all()
            );
            $dropRead = fn ($item) => ! in_array($item['id'] ?? null, $readIds);

            // Cards already on screen keep their place; new items only fill free slots.
            $updatedItems = array_merge(
                array_values(array_filter($flatExisting, $dropRead)),
                array_values(array_filter($snap['pending_items'], $dropRead))
            );
            $snap['seen_ids'] = array_values(array_unique(array_merge(
                $snap['seen_ids'] ?? [],
                $snap['ids'] ?? [],
                collect($snap['pending_items'])->pluck('id')->all()
            )));

            $defaultLimit = config('spotlight.limits.default', 4);
            $snap['items'] = $this->burstGrouper->process(collect($updatedItems))
                ->take($defaultLimit)
                ->values()
                ->toArray();

            $snap['ids'] = collect($snap['items'])->flatMap(fn ($i) => ($i['type'] ?? 'single') === 'burst' ? collect($i['items'])->pluck('id') : [$i['id']])->unique()->toArray();
            $snap['initial_count'] = count($snap['items']);

            $snap['generated_at'] = now()->toIso8601String();

            $snap['pending_items'] = [];
            $snap['pending_count'] = 0;

            SpotlightSnapshotCache::put($userId, $snap);
        }
    }
}
