<?php

namespace App\Services;

use App\Cache\ActiveTagsCache;
use App\Cache\FavoritesCache;
use App\Cache\ReminderPagesCache;
use App\Cache\SourceListCache;
use App\Cache\SourceSpotlightCache;
use App\Cache\UserCache;
use App\Cache\WatchedSourcesCache;
use App\Domain\Sources\DTO\SourceDTO;
use App\Events\Cache\SourcesChanged;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\Pulse\EmailMetricsAggregator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SourceService
{
    public function __construct(
        private EmailMetricsAggregator $metricsAggregator
    ) {}

    public function getSegmentCounts(int $userId): array
    {
        return [
            'active' => Source::query()
                ->whereHas('userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', '!=', 'disabled')
                        ->whereNull('deleted_at');
                })
                ->count(),
            'disabled' => Source::query()
                ->whereHas('userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                })
                ->count(),
        ];
    }

    public function getSourcesCount(int $userId): int
    {
        return Source::whereHas('userSettings', fn ($q) => $q->where('user_id', $userId)->where('is_favorite', false))
            ->count();
    }

    /**
     * Get the user's favorite source count.
     */
    public function getFavoritesCount(int $userId): int
    {
        return Source::whereHas('userSettings', fn ($q) => $q->where('user_id', $userId)->where('is_favorite', true))
            ->count();
    }

    /**
     * Get the user's total source count (including favorites).
     */
    public function getTotalSourcesCount(int $userId): int
    {
        return Source::whereHas('userSettings', fn ($q) => $q->where('user_id', $userId))->count();
    }

    public function isFavorite(int $sourceId)
    {
        return auth()->user()->favorites->contains($sourceId);
    }

    public function getUserSourceById(int $userId, int $sourceId): ?Source
    {
        return Source::query()
            ->whereKey($sourceId)
            ->select('sources.*')
            ->withEngagementCounts($userId)
            ->orderByLastEmailSent($userId)
            ->with([
                'userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->select(
                        'id',
                        'user_id',
                        'source_id',
                        'custom_name',
                        'custom_domain',
                        'status',
                        'is_favorite',
                        'created_at',
                        'watchlist_type'
                    ),
            ])
            ->first();
    }

    public function getUserSourceBySlug(int $userId, string $slug): ?Source
    {
        $source = Source::where('slug', $slug)->first();

        return $source
          ? $this->getUserSourceById($userId, $source->id)
          : null;
    }

    // has array mapper
    public function getUserSourceForViewer(int $userId, string|Source $source, bool $includeMetrics = false): ?array
    {
        $resolved = $source instanceof Source
          ? $this->getUserSourceById($userId, $source->id)
          : $this->getUserSourceBySlug($userId, $source);

        return $resolved
          ? $this->mapSourceForViewer($resolved, $includeMetrics)
          : null;
    }

    protected function mapSourceForViewer(Source $source, bool $includeMetrics = false): array
    {
        $metrics = [];

        if ($includeMetrics) {
            $userId = auth()->id();

            // Base query for counts
            $baseCountQuery = ExtractedEmail::where('user_id', $userId)
                ->where('source_id', $source->id)
                ->whereNull('deleted_at');

            $totalCount = (clone $baseCountQuery)->count();
            $unreadCount = (clone $baseCountQuery)->whereNull('read_at')->count();

            // 1. Heavy metrics from Aggregator
            $aggregated = $this->metricsAggregator->aggregate(auth()->user());
            $sourceMetrics = collect($aggregated['sources'])->firstWhere('sourceId', $source->id);

            if ($sourceMetrics) {
                $metrics = [
                    'read_rate' => $sourceMetrics->totalCount > 0 ? (int) (($sourceMetrics->readCount / $sourceMetrics->totalCount) * 100) : 0,
                    'engagement_rate' => $sourceMetrics->totalCount > 0 ? (int) (($sourceMetrics->engagedCount / $sourceMetrics->totalCount) * 100) : 0,
                    'monthly_volume' => $sourceMetrics->totalCount,
                    'today_count' => $sourceMetrics->todayCount,
                    'unread_count' => $unreadCount,
                    'total_count' => $totalCount,
                ];
            } else {
                $metrics = [
                    'read_rate' => 0,
                    'engagement_rate' => 0,
                    'monthly_volume' => 0,
                    'today_count' => 0,
                    'unread_count' => $unreadCount,
                    'total_count' => $totalCount,
                ];
            }
        }

        // 🌿 Use the centralized SourceDTO as the single source of truth
        return SourceDTO::fromModel($source, $metrics)->toArray();
    }

    public function getUserSourcesWithPagination(
        int $userId,
        int $page = 1,
        int $perPage = 20,
        ?string $status = null,
        array $excludeIds = [],
        ?string $tag = null
    ): LengthAwarePaginator {
        $excludeKey = ! empty($excludeIds) ? implode(',', $excludeIds) : 'none';
        $statusKey = $status ?? 'all';
        $tagKey = $tag ?? 'any';
        $suffix = "{$page}:{$perPage}:{$statusKey}:{$excludeKey}:{$tagKey}";

        return SourceListCache::remember(
            $userId,
            function () use ($userId, $perPage, $status, $page, $excludeIds, $tag) {
                $sources = Source::query()
                    ->forUser($userId)
                    ->when($tag !== null, fn ($q) => $q->shownUnderTag($tag))
                    ->when(! empty($excludeIds), fn ($q) => $q->whereNotIn('sources.id', $excludeIds))
                    ->select('sources.*')
                    ->withEngagementCounts($userId)
                    ->with([
                        'userSettings' => fn ($q) => $q->where('user_id', $userId)
                            ->select(
                                'id',
                                'user_id',
                                'source_id',
                                'custom_name',
                                'custom_domain',
                                'status',
                                'is_favorite',
                                'created_at',
                                'watchlist_type'
                            ),
                    ]);

                if ($status === 'active') {
                    $sources->whereDoesntHave('userSettings', function ($q) use ($userId) {
                        $q->where('user_id', $userId)
                            ->where('status', 'disabled')
                            ->whereNull('deleted_at');
                    });
                } elseif ($status === 'disabled') {
                    $sources->whereHas('userSettings', function ($q) use ($userId) {
                        $q->where('user_id', $userId)
                            ->where('status', 'disabled')
                            ->whereNull('deleted_at');
                    });
                }

                return $sources
                    ->orderByLastEmailSent($userId)
                    ->paginate($perPage, ['sources.*'], 'page', $page);
            },
            $suffix
        );
    }

    // public function getUnreadMessagesForSource(int $userId, int $sourceId)
    // {
    //   return ExtractedEmail::query()
    //     ->where('source_id', $sourceId)
    //     ->where('user_id', $userId)
    //     ->whereNull('read_at')
    //     ->orderByDesc('sent_at')
    //     ->limit(10)
    //     ->get(['id', 'subject', 'created_at']);
    // }

    // withuout favorite pivot table
    public function getUserFavoritesWithCounts(int $userId, bool $useCache = true): Collection
    {
        return $this->getUserTaggedSourcesWithCounts(
            $userId,
            FavoritesCache::class,
            fn ($q) => $q->where('is_favorite', true),
            $useCache
        );
    }

    public function getUserWatchedWithCounts(int $userId, bool $useCache = true): Collection
    {
        return $this->getUserTaggedSourcesWithCounts(
            $userId,
            WatchedSourcesCache::class,
            fn ($q) => $q->whereNotNull('watchlist_type'),
            $useCache
        );
    }

    /**
     * @param  class-string<UserCache>  $cacheClass
     */
    private function getUserTaggedSourcesWithCounts(int $userId, string $cacheClass, callable $filter, bool $useCache = true): Collection
    {
        $query = function () use ($userId, $filter) {

            return Source::query()
                ->forUser($userId)
                ->select(['id', 'source_name', 'slug', 'primary_domain', 'source_icon'])
                ->withEngagementCounts($userId)
                ->with([
                    'userSettings' => fn ($q) => $q->where('user_id', $userId)
                        ->whereNull('deleted_at')
                        ->limit(1),
                ])
                ->whereHas(
                    'userSettings',
                    function ($q) use ($userId, $filter) {
                        $q->where('user_id', $userId)->whereNull('deleted_at');
                        $filter($q);
                    }
                )
                ->orderByLastEmailSent($userId)
                ->get()
                ->map(fn (Source $source) => $this->withUserFlags($source));
        };

        if (! $useCache) {
            $cacheClass::invalidate($userId);
        }

        return $cacheClass::remember($userId, $query);
    }

    /**
     * Sidebar "Recently read": deduplicated sources of the user's most recently engaged
     * updates, newest first, excluding favorites. Uses engaged_at so opening without
     * reading does not appear here.
     */
    public function getUserRecentlyReadSources(int $userId, int $limit = 5): Collection
    {
        $lastRead = DB::table('extracted_emails')
            ->select('source_id', DB::raw('MAX(engaged_at) as last_engaged_at'))
            ->where('user_id', $userId)
            ->whereNotNull('engaged_at')
            ->whereNull('deleted_at')
            ->groupBy('source_id');

        return Source::query()
            ->forUser($userId)
            ->joinSub($lastRead, 'last_read', 'last_read.source_id', '=', 'sources.id')
            ->select(['sources.id', 'source_name', 'slug', 'primary_domain', 'source_icon'])
            ->withLastEmailSent($userId)
            ->withEngagementCounts($userId)
            ->with([
                'userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at')
                    ->limit(1),
            ])
            ->whereDoesntHave('userSettings', fn ($q) => $q->where('user_id', $userId)
                ->where(fn ($q) => $q->where('status', 'disabled')->orWhere('is_favorite', true))
                ->whereNull('deleted_at'))
            ->orderByDesc('last_read.last_engaged_at')
            ->limit($limit)
            ->get()
            ->map(fn (Source $source) => $this->withUserFlags($source));
    }

    /**
     * Sources matching the selected topic set, ordered by latest update.
     *
     * @param  array<int, string>  $topics
     */
    public function getTopicsSources(int $userId, array $topics, int $limit = 8): Collection
    {
        if ($topics === []) {
            return collect();
        }

        $lastSent = DB::table('extracted_emails')
            ->select('source_id', DB::raw('MAX(sent_at) as last_sent_at'))
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->groupBy('source_id');

        return Source::query()
            ->forUser($userId)
            ->shownUnderTags($topics)
            ->joinSub($lastSent, 'last_sent', 'last_sent.source_id', '=', 'sources.id')
            ->select(['sources.id', 'source_name', 'slug', 'primary_domain', 'source_icon'])
            ->withLastEmailSent($userId)
            ->withEngagementCounts($userId)
            ->with([
                'userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at')
                    ->limit(1),
            ])
            ->whereDoesntHave('userSettings', fn ($q) => $q->where('user_id', $userId)
                ->where('status', 'disabled')
                ->whereNull('deleted_at'))
            ->orderByDesc('last_sent.last_sent_at')
            ->limit($limit)
            ->get()
            ->map(fn (Source $source) => $this->withUserFlags($source));
    }

    /**
     * Sources the user follows that are shown under a topic, for the topic aside.
     * Disabled sources are left out, newest email first. Uncached: only read while a topic page is open.
     *
     * @return Collection<int, Source>
     */
    public function getTopicSources(int $userId, string $topic, int $limit = 40): Collection
    {
        return Source::query()
            ->forUser($userId)
            ->shownUnderTag($topic)
            ->select(['sources.id', 'source_name', 'slug', 'primary_domain', 'source_icon'])
            ->withEngagementCounts($userId)
            ->with([
                'userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at')
                    ->limit(1),
            ])
            ->whereDoesntHave('userSettings', fn ($q) => $q->where('user_id', $userId)
                ->where('status', 'disabled')
                ->whereNull('deleted_at'))
            ->orderByLastEmailSent($userId)
            ->limit($limit)
            ->get()
            ->map(fn (Source $source) => $this->withUserFlags($source));
    }

    /**
     * Counts and user setting fields expected by sidebar rows.
     */
    private function withUserFlags(Source $source): Source
    {
        $userSetting = $source->userSettings->first();

        $source->setAttribute('total_emails_count', $source->total_emails_count ?? 0);
        $source->setAttribute('read_emails_count', $source->read_emails_count ?? 0);
        $source->setAttribute('unread_emails_count', $source->unread_emails_count ?? 0);
        $source->setAttribute('engaged_emails_count', $source->engaged_emails_count ?? 0);
        $source->setAttribute('is_pinned', $userSetting?->is_pinned ?? false);
        $source->setAttribute('is_disabled', $userSetting?->status === 'disabled');
        $source->setAttribute('is_favorite', (bool) ($userSetting?->is_favorite ?? false));
        $source->setAttribute('is_watched', $userSetting?->watchlist_type !== null);

        if ($userSetting?->custom_name) {
            $source->source_name = $userSetting->custom_name;
        }

        return $source;
    }

    /**
     * Update source domain and clear caches.
     */
    public function updateSourceMeta(int $userId, int $sourceId, ?string $domain = null, ?string $name = null): bool
    {
        try {
            DB::beginTransaction();

            $updateData = [];
            if ($domain !== null) {
                $updateData['custom_domain'] = trim($domain);
            }
            if ($name !== null) {
                $updateData['custom_name'] = trim($name);
            }

            if (empty($updateData)) {
                DB::rollBack();

                return true;
            }

            // Update the existing setting directly
            $affectedRows = UserSourceSetting::where('user_id', $userId)
                ->where('source_id', $sourceId)
                ->update($updateData);

            if ($affectedRows === 0) {
                throw new \Exception('User has no settings record for this source. Source cannot be updated.');
            }

            $this->clearUserSourcesCache($userId);
            $this->clearSourceSpecificCache($userId, $sourceId);

            DB::commit();

            SourcesChanged::dispatch($userId);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('User source settings update failed: '.$e->getMessage(), [
                'user_id' => $userId,
                'source_id' => $sourceId,
                'domain' => $domain,
                'name' => $name,
            ]);

            return false;
        }
    }

    // new cache tag
    public function clearUserSourcesCache(int $userId): void
    {
        try {
            SourceListCache::invalidate($userId);
            ActiveTagsCache::invalidate($userId);
            FavoritesCache::invalidate($userId);
            WatchedSourcesCache::invalidate($userId);
            SourceSpotlightCache::invalidate($userId);
            ReminderPagesCache::invalidate($userId);

            Log::info('User sources cache cleared', ['user_id' => $userId]);
        } catch (\Exception $e) {
            Log::warning('Source cache clearing failed: '.$e->getMessage());
        }
    }

    // new cache tag
    public function clearSourceSpecificCache(int $userId, int $sourceId): void
    {
        Log::info('Source specific cache cleared', [
            'user_id' => $userId,
            'source_id' => $sourceId,
        ]);
    }
}
