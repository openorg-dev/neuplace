<?php

namespace App\Livewire;

use App\Cache\SpotlightSettingsCache;
use App\Constants\ListAction;
use App\Contracts\UpdateQueryService;
use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedSnapshotService;
use App\Domain\Feed\Spotlight\SpotlightSection;
use App\Domain\Updates\BurstGrouper;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Domain\Updates\DTO\UpdateOptions;
use App\Domain\Updates\SummaryBuilder;
use App\Domain\Updates\WatchlistService;
use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\UpdateService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

class UserUpdates extends BaseUpdates
{
    public ?int $selectedId = null;

    public bool $readyToLoad = false;

    public bool $hasRssSources = false;

    public bool $spotlightLoaded = false;

    public bool $watchlistLoaded = false;

    public bool $weeklyDeltaLoaded = false;

    public ?int $unreadWeeklyDelta = null;

    public int $spotlightPendingCount = 0;

    public int $spotlightInitialCount = 0;

    public function getListeners()
    {
        return [];
    }

    public string $type = 'all';

    public array $modeHistory = [];

    public array $spotlight = [];

    public array $watchlist = [];

    public array $intelligenceSummary = [];

    public array $initialCounts = [];

    public ?int $pollingInterval = null;

    /**
     * Set only while the page is being entered (mount), so read Spotlight cards leave then
     * and never during polls, swaps or reloads. Deliberately not persisted between requests.
     */
    protected bool $enteringSpotlight = false;

    /**
     * Raw models kept for re-grouping on infinite scroll without double Livewire serialization.
     */
    protected ?Collection $rawUpdates = null;

    public function hydrate(): void
    {
        //
    }

    #[On('business.list.status.changed')]
    public function handleListStatusChanged($action = null, $ids = [], $data = []): void
    {
        // Toggle events do not change list order/membership; preserve navigation state.
        $toggleActions = [
            'items_favorite_toggled',
            'items_watchlist_toggled',
            'items_mute_toggled',
            'items_disable_toggled',
            'items_penalized_toggled',
        ];

        if (in_array($action, $toggleActions, true)) {
            if (in_array($action, ['items_mute_toggled', 'items_disable_toggled', 'items_penalized_toggled'], true)) {
                if (in_array($action, ['items_mute_toggled', 'items_disable_toggled'], true)) {
                    if ($userId = Auth::id()) {
                        app(WatchlistService::class)->clearCache($userId);
                    }
                    $this->watchlistLoaded = false;
                }

                return;
            }

            // On the Favorites and Watchlist pages a row stays until the page is reloaded, as on
            // Saved: a mistaken click can be undone from the same row.
            if (in_array($this->mode, ['favorites', 'watchlist'], true)) {
                if ($userId = Auth::id()) {
                    app(WatchlistService::class)->clearCache($userId);
                }

                return;
            }

            $savedNavIds = $this->navigationIds;
            $savedIndex = $this->currentIndex;
            $savedItem = $this->update_item;

            if ($userId = Auth::id()) {
                app(WatchlistService::class)->clearCache($userId);
            }
            $this->watchlistLoaded = false;

            $this->loadFeeds();

            $this->navigationIds = $savedNavIds;
            $this->currentIndex = $savedIndex;
            $this->update_item = $savedItem;

            return;
        }

        if ($userId = Auth::id()) {
            app(WatchlistService::class)->clearCache($userId);
        }
        $this->watchlistLoaded = false;

        $this->loadFeeds();
    }

    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshWatchlist(): void
    {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        $savedNavIds = $this->navigationIds;
        $savedIndex = $this->currentIndex;
        $savedItem = $this->update_item;

        app(WatchlistService::class)->clearCache($userId);
        $this->watchlist = app(WatchlistService::class)->getItems($userId);
        $this->watchlistLoaded = true;

        $this->navigationIds = $savedNavIds;
        $this->currentIndex = $savedIndex;
        $this->update_item = $savedItem;
    }

    #[On('home-feed-updated')]
    public function reloadHomeFeed(): void
    {
        if ($userId = Auth::id()) {
            app(WatchlistService::class)->clearCache($userId);
        }

        $this->watchlistLoaded = false;
        $this->spotlightLoaded = false;
        $this->spotlightPendingCount = 0;
        $this->spotlightInitialCount = 0;

        $this->loadFeeds();
    }

    #[On('dashboard-mode-refresh')]
    public function refreshModeFromUrl(?string $newMode = null): void
    {
        $newMode = $newMode ?: 'updates';

        $this->modeHistory[$this->mode] = [
            'page' => $this->page,
            'type' => $this->type,
            'config' => $this->config,
        ];

        if (count($this->modeHistory) > 10) {
            $this->modeHistory = array_slice($this->modeHistory, -10, 10, true);
        }

        $this->mode = $newMode;

        if (isset($this->modeHistory[$newMode])) {
            $history = $this->modeHistory[$newMode];
            $this->page = $history['page'] ?? 1;
            $this->type = $history['type'] ?? 'all';
            $this->config = $this->getPageConfig();

            $this->loadFeeds();
            $this->dispatch('dashboard-mode-restored', mode: $this->mode);
        } else {
            $this->config = $this->getPageConfig();
            $this->loadFeeds();
        }
    }

    public function mount(?string $mode = null): void
    {
        // Fix: Deep-links provide 'mode' as a route parameter, not just a default.
        $this->mode = $mode
          ?? request()->route('mode')
          ?? request()->route()?->defaults['mode']
          ?? 'updates';

        $this->enteringSpotlight = true;
        $this->config = $this->getPageConfig();
        $this->pollingInterval = config('spotlight.polling_interval', 60);

        // Use URL parameter 'unread_only' or fallback to cookie for persistent state
        $this->showUnreadOnly = filter_var(
            request('unread_only', request()->cookie('onlyUnread', false)),
            FILTER_VALIDATE_BOOLEAN
        );

        if (in_array($this->mode, ['updates', 'recently-read', 'saved', 'unread', 'trash', 'favorites', 'watchlist'])) {
            $this->showTodaySection = true;
        } else {
            $this->showTodaySection = false;
        }

        if ($this->mode === 'unread') {
            $this->showUnreadOnly = true;
        }

        $isSpaNavigate = request()->hasHeader('X-Livewire')
            || request()->hasHeader('X-Livewire-Navigate')
            || request()->ajax();
        if ($isSpaNavigate) {
            $this->loadData(); // loadFeeds() + readyToLoad = true
        } elseif (in_array($this->mode, ['updates', 'recently-read', 'saved', 'favorites', 'watchlist'])) {
            $this->loadFeeds();
        } else {
            $this->loadInitialUpdates();
        }
    }

    public function loadData(): void
    {
        $this->hasError = false;
        $this->errorMessage = '';
        $this->loadFeeds(); // 👈 Use specialized logic for UserUpdates
        $this->readyToLoad = true;
    }

    /**
     * 🎯 DASHBOARD SPECIFIC FLATTENING:
     * Includes Spotlight items at the beginning of the sequence.
     */
    protected function getFlattenedUpdates(): Collection
    {
        if ($this->flattenedCache) {
            return $this->flattenedCache;
        }

        $flat = collect();

        // 🎯 NAVIGATION STABILITY: We ONLY navigate through the main feed (Today + Older).
        // Spotlight items are excluded from the map to prevent "jumping" to the top
        // when an item exists in both sections.
        if (! empty($this->updates)) {
            foreach ($this->updates as $item) {
                $type = data_get($item, 'type');
                if ($type === 'burst') {
                    $subItems = data_get($item, 'items', []);
                    foreach ($subItems as $subItem) {
                        $flat->push($subItem);
                    }
                } else {
                    $flat->push($item);
                }
            }
        }

        // Ensure unique items and filter out any invalid data
        $uniqueFlat = $flat->filter(fn ($u) => ($u['id'] ?? 0) > 0)->unique('id')->values();

        $this->flattenedCache = $uniqueFlat;

        return $uniqueFlat;
    }

    protected function getFlattenedUpdatesForSection(?string $section = null): Collection
    {
        if (! $section || in_array($section, ['all', 'today', 'older'])) {
            return $this->getFlattenedUpdates();
        }

        $items = match ($section) {
            'spotlight' => $this->spotlight ?? [],
            'watchlist' => $this->watchlist ?? [],
            default => null,
        };

        if ($items === null) {
            return $this->getFlattenedUpdates();
        }

        $flat = collect();
        foreach ($items as $item) {
            $type = data_get($item, 'type');
            if ($type === 'burst') {
                $subItems = data_get($item, 'items', []);
                foreach ($subItems as $subItem) {
                    $flat->push($subItem);
                }
            } else {
                $flat->push($item);
            }
        }

        return $flat->filter(fn ($u) => ($u['id'] ?? 0) > 0)->unique('id')->values();
    }

    public function handleSyncCompleted(int $userId, array $stats, array $affectedSourceIds)
    {
        $this->watchlistLoaded = false;

        // For UserUpdates, we refresh the entire feed.
        $this->loadFeeds();

        $this->dispatch('updates-prepended', count: $stats['new_updates'] ?? 0);
    }

    protected function syncCountsFromArray(array $sources): void
    {
        foreach ($sources as $src) {
            $data = isset($src['source']) ? $src['source'] : $src;
            $id = $data['id'] ?? ($src['id'] ?? null);

            if (! $id) {
                continue;
            }

            $this->initialCounts[$id] = [
                'total' => (int) ($data['total_count'] ?? 0),
                'read' => (int) ($data['read_count'] ?? 0),
                'engagement' => (int) ($data['engaged_count'] ?? 0),
                'unread' => (int) ($data['unread_count'] ?? 0),
            ];
        }
    }

    public function loadFeeds(): void
    {
        Log::debug('[loadFeeds] Entered', ['page' => $this->page, 'mode' => $this->mode]);
        $this->hasError = false;
        $this->errorMessage = '';
        $this->navigationIds = [];
        $this->flattenedCache = null;

        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        $this->hasRssSources = Source::where('source_type', SourceType::Rss)->exists();

        // 🧠 Spotlight limit uses its own unread count, which still excludes disabled sources
        // (the badge count below includes them, to match the list)
        $queryService = app(UpdateQueryService::class);
        $this->unreadCount = $queryService->getUnreadCount($userId);
        $spotlightUnreadCount = $queryService->getSpotlightUnreadCount($userId);

        if (! $this->weeklyDeltaLoaded && in_array($this->mode, ['updates', 'unread'], true)) {
            $this->unreadWeeklyDelta = $queryService->getUnreadWeeklyDelta($userId);
            $this->weeklyDeltaLoaded = true;
        }

        if (! $this->watchlistLoaded) {
            $this->watchlist = app(WatchlistService::class)->getItems($userId);
            $this->watchlistLoaded = true;
        }

        $user = Auth::user();
        if (! $user?->showsSpotlight()) {
            $this->spotlight = [];
            $this->spotlightPendingCount = 0;
            $this->spotlightInitialCount = 0;
            $this->spotlightLoaded = true;
        } elseif (! $this->spotlightLoaded) {
            $section = app(SpotlightSection::class);
            $feed = app(FeedSnapshotService::class);
            $context = new FeedContext(unreadCount: $spotlightUnreadCount);
            $sourceType = $this->type !== 'all' ? $this->type : null;

            // Page entry prunes read cards and builds the list when there is none; every other
            // reload only reads it. The stored list is always the unfiltered one; a type filter
            // only narrows what is shown, so switching filters never brings pruned cards back.
            $view = ($this->enteringSpotlight || ! $feed->exists($user, $section))
                ? $feed->enter($user, $section, $context, persist: true, sourceType: $sourceType)
                : $feed->view($user, $section, $context, $sourceType);

            $this->spotlight = $view['cards'];
            $this->spotlightPendingCount = $view['pending_count'];
            $this->spotlightInitialCount = $view['caught_up'] ? 1 : count($view['cards']);
            // Another request was still building the list: leave it unloaded so the next load retries.
            $this->spotlightLoaded = ! $view['busy'];
        }

        try {
            $this->isLoading = true;
            $tsField = $this->config['timestampField'] ?? 'sent_at';

            // 🎯 UNIFIED FEED QUERY:
            // We no longer split Today/Older at the DB level.
            // We use a single query for the entire feed.
            $effectivePage = $this->page;

            $countOptions = new UpdateOptions(
                includeRead: ! $this->showUnreadOnly,
                sourceType: $this->type
            );
            $this->totalCount = $queryService->forMode($userId, $this->mode, $countOptions)->count();
            $this->lastPage = (int) ceil($this->totalCount / $this->perPage);

            $options = new UpdateOptions(
                limit: $effectivePage * $this->perPage, // 🚀 Load all pages up to reached depth
                includeRead: ! $this->showUnreadOnly,
                sourceType: $this->type
            );

            $rawItems = $queryService->forMode($userId, $this->mode, $options)->get();

            $tz = $user?->timezone ?? 'UTC';
            $stripEmojis = $user?->preferences['appearance']['strip_emojis'] ?? false;
            // Transform and Group
            $dtos = $rawItems->map(fn (ExtractedEmail $m) => UpdateDTO::fromModel($m, null, $tz, $stripEmojis)->toLeanArray());
            // 🚀 STORE FLAT: No grouping at this stage to avoid sync issues
            $this->updates = $dtos->toArray();

            $this->syncDeepLinkMetadata();

            // 🧠 BUILD INTELLIGENCE SUMMARY from the unified collection
            // We filter the $updates collection in memory to identify today's items.
            $todayStart = now()->startOfDay();
            $updatesColl = collect($this->updates);

            $todayGrouped = $updatesColl->filter(function ($u) use ($todayStart) {
                $ts = $this->getUpdateTimestamp($u);

                return $ts && $ts->greaterThanOrEqualTo($todayStart);
            });

            $olderGrouped = $updatesColl->reject(function ($u) use ($todayStart) {
                $ts = $this->getUpdateTimestamp($u);

                return $ts && $ts->greaterThanOrEqualTo($todayStart);
            });

            $this->intelligenceSummary = app(SummaryBuilder::class)->build($userId, [
                'today' => $todayGrouped,
                'older' => $olderGrouped,
                'spiking' => collect(),
                'worth_reading' => collect(),
                'hot' => collect($this->spotlight),
            ]);

        } catch (\Throwable $e) {
            $this->handleException($e, 'Feed load failure', overrideMessage: 'Your feed could not be loaded. Please try again.');
            $this->hasError = true;
        } finally {
            $this->isLoading = false;
        }
    }

    /**
     * Action: Reduce weight for a source
     */
    public function lessFromSource(int $sourceId): void
    {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        // Authorization + rate limit, as the other source actions do: a user may only
        // change their own sources, and never create a setting for someone else's.
        try {
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'less-action', 'view');

            $setting = UserSourceSetting::firstOrCreate(
                ['user_id' => $userId, 'source_id' => $sourceId]
            );

            // Toggle logic: If already penalized (weight < 1), restore to 1. Else, penalize to 0.5.
            if ($setting->intelligence_weight < 1.0) {
                $setting->update(['intelligence_weight' => 1.0]);
                $isPenalized = false;
                $this->dispatchCompleted('Source preferences restored to normal', [], 'source.preference');
            } else {
                $setting->update(['intelligence_weight' => 0.5]);
                $isPenalized = true;
                $this->dispatchCompleted('We will show you less from this source', [], 'source.preference');
            }

            SpotlightSettingsCache::invalidate($userId);

            $this->dispatch(
                'business.list.status.changed',
                action: 'items_penalized_toggled',
                ids: [$sourceId],
                data: ['isSourcePenalized' => $isPenalized]
            );
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('less-toggle-failed', sourceId: $sourceId);
            $this->dispatchFailed('Could not update source preferences');
        }
    }

    public function toggleUnread(): void
    {
        $this->showUnreadOnly = ! $this->showUnreadOnly;
        Cookie::queue('onlyUnread', $this->showUnreadOnly ? 'true' : 'false', 43200);
        $this->loadFeeds();
    }

    public function markAllAsRead(bool $suppressToast = false, ?string $clientToastId = null): void
    {
        parent::markAllAsRead($suppressToast, $clientToastId);
        $userId = Auth::id();
        SpotlightSettingsCache::invalidate($userId);
        app(WatchlistService::class)->clearCache($userId);
        $this->watchlistLoaded = false;
        $this->spotlightLoaded = false;
        $this->loadFeeds();
    }

    /**
     * "Clean subjects" rewrote existing titles in the background. Spotlight is held in this
     * component's state after its first load, so reload it (and the feeds) from the now-clean
     * cache instead of waiting for a full page reload.
     */
    #[On('business.subjects.cleaned')]
    public function reloadAfterSubjectCleanup(): void
    {
        $this->spotlightLoaded = false;
        $this->loadFeeds();
    }

    public function refreshSpotlight(): void
    {
        $userId = Auth::id();
        $user = Auth::user();

        $busy = false;
        if ($userId && $user) {
            // The swap (or the entry it falls back to) already returns the new list: use it
            // instead of reading it a second time in loadFeeds.
            $view = app(FeedSnapshotService::class)->swap(
                $user,
                app(SpotlightSection::class),
                new FeedContext(unreadCount: app(UpdateQueryService::class)->getSpotlightUnreadCount($userId)),
                $this->type !== 'all' ? $this->type : null,
            );
            $busy = $view['busy'];

            // While another request builds the list, keep what is on screen.
            if (! $busy) {
                $this->spotlight = $view['cards'];
                $this->spotlightPendingCount = $view['pending_count'];
                $this->spotlightInitialCount = $view['caught_up'] ? 1 : count($view['cards']);
            }
        }

        $this->spotlightLoaded = true;
        $this->loadFeeds();
        // Still being built elsewhere: the next poll loads it.
        $this->spotlightLoaded = ! $busy;
    }

    public function dismissSpotlightItem(string|int $itemId): void
    {
        $this->spotlight = collect($this->spotlight)
            ->map(function ($item) use ($itemId) {
                if (($item['type'] ?? '') === 'burst') {
                    $item['items'] = collect($item['items'] ?? [])
                        ->filter(fn ($sub) => (string) ($sub['id'] ?? '') !== (string) $itemId)
                        ->values()
                        ->toArray();
                    $item['count'] = count($item['items']);
                    $item['unread_count'] = collect($item['items'])
                        ->filter(fn ($sub) => empty($sub['read_at']))
                        ->count();
                }

                return $item;
            })
            ->filter(function ($item) use ($itemId) {
                if (($item['type'] ?? '') === 'burst') {
                    return $item['count'] > 0;
                }

                return (string) ($item['id'] ?? '') !== (string) $itemId;
            })
            ->values()
            ->toArray();

        if ($user = Auth::user()) {
            app(FeedSnapshotService::class)->hide($user, app(SpotlightSection::class), (string) $itemId);
        }
    }

    public function clearSaved(): void
    {
        $this->ensureUserIsAuthenticated();
        $this->checkRateLimit('clear-saved', maxAttempts: 5, decaySeconds: 300);
        $userId = Auth::id();
        $query = ExtractedEmail::where('user_id', $userId)->whereNotNull('saved_at');
        $count = (clone $query)->count();

        if ($count > 0) {
            $query->delete();
            $this->dispatchListAction(ListAction::ITEMS_REMOVED, [], ['type' => 'saved']);
            $this->page = 1;
            $this->loadFeeds();
            $this->dispatchCompleted("{$count} saved items moved to trash", [], 'update.delete', null, ['count' => $count]);
        } else {
            $this->dispatchInfo('No saved items to clear');
        }
    }

    public function clearRecent(): void
    {
        $this->ensureUserIsAuthenticated();
        $this->checkRateLimit('clear-recent', maxAttempts: 5, decaySeconds: 300);
        $userId = Auth::id();

        // We only want to clear items that are recently read (engaged_at)
        // AND not already archived (is_archived != 0)
        $query = ExtractedEmail::where('user_id', $userId)
            ->whereNotNull('engaged_at')
            ->where(function ($q) {
                $q->where('is_archived', '!=', 0)
                    ->orWhereNull('is_archived');
            });

        $count = (clone $query)->count();

        if ($count > 0) {
            $query->update(['is_archived' => 0]);
            $this->dispatchListAction(ListAction::ITEMS_REMOVED, [], ['type' => 'recently-read']);
            $this->page = 1;
            $this->loadFeeds();
            $this->dispatchCompleted("{$count} items removed from reading history", [], 'update.recently_read', null, ['count' => $count]);
        } else {
            $this->dispatchInfo('Reading history is already empty');
        }
    }

    #[On('ui.show.unread.filter.updated')]
    public function handleUnreadFilterUpdate($filter): void
    {
        $this->showUnreadOnly = (bool) $filter;
        $this->loadFeeds();
    }

    #[Computed]
    public function hasWatchedSources(): bool
    {
        return UserSourceSetting::where('user_id', Auth::id())
            ->whereNotNull('watchlist_type')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'disabled'))
            ->exists();
    }

    /**
     * End of the Spotlight learning period, or null outside it.
     */
    #[Computed]
    public function spotlightLearningEndsAt(): ?\Illuminate\Support\Carbon
    {
        $user = Auth::user();

        return $user?->isLearningSources() ? $user->spotlightLearningEndsAt() : null;
    }

    /**
     * "Top topics" strip between Spotlight and Watchlist.
     * Cached briefly for polling; cleared under the user's tag when a source is disabled.
     *
     * @return array<int, array{key: string, label: string, sources: int, unread: int, faces: array<int, array{name: string, domain: ?string, avatar: ?string}>}>
     */
    #[Computed]
    public function activeTags(): array
    {
        return app(UpdateService::class)->activeTagsForUser(Auth::user());
    }

    #[Computed]
    public function mainTitle(): string
    {
        $tz = Auth::user()?->timezone ?? 'UTC';

        return collect($this->groupedUpdates)->contains(function ($u) use ($tz) {
            $ts = data_get($u, 'type') === 'burst' ? data_get($u, 'latest_timestamp') : data_get($u, 'sent_at');

            return $ts && Carbon::parse($ts)->timezone($tz)->isToday();
        }) ? "Today's activity" : 'Recent updates';
    }

    /**
     * Poll-driven refresh for Spotlight and pending insights
     */
    public function refreshIntelligenceSummary(): void
    {
        $user = Auth::user();
        if (! $user || ! $user->showsSpotlight()) {
            return;
        }

        // The list was not loaded (another request was building it): load it now.
        if (! $this->spotlightLoaded) {
            $this->loadFeeds();

            return;
        }

        $userId = $user->id;
        $queryService = app(UpdateQueryService::class);
        $this->unreadCount = $queryService->getUnreadCount($userId);

        if (! $this->weeklyDeltaLoaded && in_array($this->mode, ['updates', 'unread'], true)) {
            $this->unreadWeeklyDelta = $queryService->getUnreadWeeklyDelta($userId);
            $this->weeklyDeltaLoaded = true;
        }

        // Only the pending list changes; the shown list is never touched by a poll.
        $hasPending = app(FeedSnapshotService::class)->refresh(
            $user,
            app(SpotlightSection::class),
            new FeedContext(unreadCount: $queryService->getSpotlightUnreadCount($userId)),
        );

        if (($this->spotlightPendingCount > 0) === $hasPending) {
            $this->skipRender();

            return;
        }

        $this->spotlightPendingCount = $hasPending ? max(1, $this->spotlightPendingCount) : 0;
    }

    protected function loadUpdates(int $page, int $perPage): Collection
    {
        $userId = Auth::id();
        if (! $userId) {
            return collect();
        }

        $queryService = app(UpdateQueryService::class);
        $tsField = $this->config['timestampField'] ?? 'sent_at';

        // 🎯 SATURATION LOOP:
        // If BurstGrouper shrinks our page too much, we fetch more items
        // until we have a satisfactory amount of "visible" cards.
        $allProcessed = collect();
        $currentPage = $page;
        $this->lastRawCount = 0;

        $loopCount = 0;
        do {
            $loopCount++;
            $options = new UpdateOptions(
                limit: $perPage,
                includeRead: ! $this->showUnreadOnly,
                sourceType: $this->type
            );

            $builder = $queryService->forMode($userId, $this->mode, $options);

            $rawItems = $builder->offset(($currentPage - 1) * $perPage)
                ->with(['source.userSettings' => fn ($q) => $q->where('user_id', $userId)])
                ->get();

            $user = Auth::user();
            $tz = $user?->timezone ?? 'UTC';
            $stripEmojis = $user?->preferences['appearance']['strip_emojis'] ?? false;
            $dtos = $rawItems->map(fn (ExtractedEmail $u) => UpdateDTO::fromModel($u, null, $tz, $stripEmojis)->toLeanArray());
            $allProcessed = $allProcessed->concat($dtos);

            // 🧠 GROUP-BASED SATURATION: Check if the flat items collected so far
            // produce at least 5 groups when processed by the BurstGrouper.
            $currentGroupCount = app(BurstGrouper::class)->process($allProcessed, $tsField)->count();

            // 🛡️ SAFETY: Break if threshold met OR end of results OR hit safety limit (3 pages)
            if ($currentGroupCount >= 5 || $rawItems->count() < $perPage || $loopCount >= 3) {
                $this->page = $currentPage; // 🚀 SYNC: Update the master page to the actual depth reached
                break;
            }

            $currentPage++;
        } while ($currentPage < $this->lastPage);

        // 🎯 CAPTURE THE REACHED PAGE:
        // This will be committed to $this->page in commitPending()

        return $allProcessed;
    }

    /**
     * Resolve appropriate layout based on route context
     */
    protected function resolveLayout(): string
    {
        $layout = (request()->route()?->defaults['layout'] ?? 'app') === 'viewer'
          ? 'components.layouts.viewer'
          : 'components.layouts.app';

        return $layout;
    }

    public function placeholder(): View
    {
        return view('livewire.updates.placeholder', [
            'mode' => $this->mode,
            'config' => $this->getPageConfig(),
        ])->layout($this->resolveLayout());
    }

    #[Computed]
    public function groupedUpdates(): array
    {
        $config = $this->getPageConfig();
        $tsField = $config['timestampField'] ?? 'sent_at';

        return app(BurstGrouper::class)
            ->process(collect($this->updates), $tsField)
            ->toArray();
    }

    public function render(): View
    {
        $isSpaNavigate = request()->hasHeader('X-Livewire')
          || request()->hasHeader('X-Livewire-Navigate')
          || request()->ajax();

        if (! $this->hasError && ! $this->readyToLoad && ! $isSpaNavigate) {
            return $this->placeholder();
        }

        $viewName = match ($this->mode) {
            'saved' => 'livewire.updates.saved',
            'recently-read' => 'livewire.updates.recently-read',
            'trash' => 'livewire.updates.trash',
            'unread' => 'livewire.updates.unread',
            'favorites' => 'livewire.updates.favorites',
            'watchlist' => 'livewire.updates.watchlist',
            default => 'livewire.updates.index',
        };

        $config = $this->getPageConfig();

        // 🎨 GROUP ON RENDER: The only place where BurstGrouper is called.
        // This ensures consistency across the entire list regardless of how it was loaded.
        $infiniteScrollEnabled = ($this->page < $this->lastPage);
        $viewData = [
            'groupedUpdates' => $this->groupedUpdates,
            'totalCount' => $this->totalCount,
            'viewMode' => 'list',
            'isViewer' => (request()->route()?->defaults['layout'] ?? 'app') === 'viewer',
            'collectionItemType' => $config['collectionItemType'],
            'infiniteScrollEnabled' => $infiniteScrollEnabled,
            'unreadCount' => $this->unreadCount,
            'unreadWeeklyDelta' => $this->unreadWeeklyDelta,
        ];

        if ($this->mode === 'updates') {
            $viewData['spotlight'] = $this->spotlight;
            $viewData['watchlist'] = $this->watchlist;
        }

        return $this->renderWithInfiniteScroll($viewName, $viewData)->layout($this->resolveLayout());
    }

    protected function getPageConfig(): array
    {
        return match ($this->mode) {
            'saved' => [
                'collectionItemType' => 'saved',
                'timestampField' => 'saved_at',
            ],
            'recently-read' => [
                'collectionItemType' => 'recently-read',
                'timestampField' => 'engaged_at',
            ],
            'trash' => [
                'collectionItemType' => 'trash',
                'timestampField' => 'deleted_at',
            ],
            'unread' => [
                'collectionItemType' => 'unread',
                'timestampField' => 'sent_at',
            ],
            'favorites' => [
                'collectionItemType' => 'favorites',
                'timestampField' => 'sent_at',
            ],
            'watchlist' => [
                'collectionItemType' => 'watchlist',
                'timestampField' => 'sent_at',
            ],
            default => [
                'collectionItemType' => 'updates',
                'timestampField' => 'sent_at',
            ],
        };
    }
}
