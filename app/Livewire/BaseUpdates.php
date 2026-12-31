<?php

namespace App\Livewire;

use App\Contracts\UpdateQueryService;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Domain\Updates\DTO\UpdateOptions;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Services\BulkActionService;
use App\Services\Pulse\EmailMetricsAggregator;
use App\Services\Search\SearchService;
use App\Services\SourceService;
use App\Services\UpdateService;
use App\Services\Viewer\SourcePayloadBuilder;
use App\Support\EmailRenderUrl;
use App\Support\OriginalUrl;
use App\Traits\DispatchableNotifications;
use App\Traits\HandlesUpdateNavigation;
use App\Traits\Search\WithSearchValidation;
use App\Traits\Updates\HasListActions;
use App\Traits\Updates\HasUpdateActions;
use App\Traits\Updates\ResolvesSourceMetrics;
use App\Traits\WithAuthorizationChecks;
use App\View\Components\Avatar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

abstract class BaseUpdates extends BaseComponent
{
    use DispatchableNotifications,
        HandlesUpdateNavigation,
        HasListActions,
        HasUpdateActions,
        ResolvesSourceMetrics,
        WithAuthorizationChecks,
        WithSearchValidation;

    protected UpdateService $updateService;

    protected SourceService $sourceService;

    protected SearchService $searchService;

    protected BulkActionService $bulkActionService;

    protected EmailMetricsAggregator $metricsAggregator;

    protected ?Collection $sourceMetrics = null;

    /** @var array<int, array> */
    public array $updates = []; // 🚀 Now stores FLAT items for maximum reliability

    protected bool $autoLoadOnMount = true;

    public array $config = [];

    public string $mode = 'updates';

    public array $selectedItems = [];

    public ?int $activeSourceId = null;

    public ?int $sourceId = null;

    public int $page = 1;

    public int $lastPage = 1;

    public int $perPage = 20;

    public string $search = '';

    public array $searchErrors = [];

    public bool $showUnreadOnly = false;

    public bool $showTodaySection = false;

    public string $todaySectionTitle = 'Today\'s activity';

    public int $todayHoursThreshold = 24;

    public ?array $update_item = null;

    public int $currentIndex = -1;

    public array $navigationIds = []; // 👈 Stable list of IDs for navigation

    public string $viewMode = 'list';

    public ?string $activeSection = null;

    public bool $hasError = false;

    public string $errorMessage = '';

    public bool $isLoading = false;

    protected int $lastRawCount = 0;

    protected ?Collection $updatesRepository = null;

    public $hasLoaded = false;

    public ?string $initialDeepLinkId = null; // 👈 Add this for hydration sync

    // select item is processing
    public bool $isProcessing = false;

    public ?int $currentlyLoadingPage = null; // 🚀 Prevent duplicate page requests

    public int $totalCount = 0;

    public int $unreadCount = 0;

    abstract protected function loadUpdates(int $page, int $perPage): Collection;

    public function boot(
        UpdateService $updateService,
        SourceService $sourceService,
        SearchService $searchService,
        BulkActionService $bulkActionService,
        EmailMetricsAggregator $metricsAggregator
    ): void {
        $this->updateService = $updateService;
        $this->sourceService = $sourceService;
        $this->searchService = $searchService;
        $this->bulkActionService = $bulkActionService;
        $this->metricsAggregator = $metricsAggregator;
    }

    /**
     * ---------------------------
     *  ONBOARDING / PREFERENCES
     * ---------------------------
     */
    /**
     * 🚀 Computed: Get the active source model if sourceId is set.
     * Used for showing contextual feedback (Pending/Failed status).
     */
    #[Livewire\Attributes\Computed]
    public function activeSource(): ?Source
    {
        if (! $this->sourceId) {
            return null;
        }

        return Source::whereHas('userSettings', function ($q) {
            $q->where('user_id', auth()->id());
        })->find($this->sourceId);
    }

    public function acknowledgeSection(string $section): void
    {
        $user = auth()->user();
        $prefs = $user->preferences ?? [];
        $acknowledged = $prefs['acknowledged_sections'] ?? [];

        if (! in_array($section, $acknowledged)) {
            $acknowledged[] = $section;
            $prefs['acknowledged_sections'] = $acknowledged;
            $user->preferences = $prefs;
            $user->save();

            $label = str($section)->replace('_', ' ')->title();
            $this->dispatchCompleted("{$label} section hidden until new updates arrive.", [], 'update.visibility');
        }
    }

    public function isSectionAcknowledged(string $section): bool
    {
        $prefs = auth()->user()->preferences ?? [];

        return in_array($section, $prefs['acknowledged_sections'] ?? []);
    }

    /**
     * ---------------------------
     *  MOUNT
     * ---------------------------
     */
    public function mount(): void
    {
        try {
            $this->viewMode = in_array(Cookie::get('viewMode'), ['list', 'grid'], true)
              ? Cookie::get('viewMode')
              : 'list';

            $this->showUnreadOnly = filter_var(
                Cookie::get('showUnreadOnly', false),
                FILTER_VALIDATE_BOOLEAN
            );

            // if ($this->autoLoadOnMount) {

            //   $this->hasLoaded = true;
            // }

            $this->loadInitialUpdates();
        } catch (\Throwable $e) {
            $this->handleException($e, 'Mount BaseUpdates');
        }
    }

    protected function loadInitialUpdates(): void
    {
        Log::debug('[loadInitialUpdates] Entered', ['page' => $this->page]);
        $this->hasError = false;
        $this->errorMessage = '';
        $this->navigationIds = []; // 🚀 CLEAR STALE NAVIGATION DATA
        $this->flattenedCache = null;

        try {
            $this->isLoading = true;

            $this->loadSourceMetrics();

            $queryService = app(UpdateQueryService::class);
            $userId = Auth::id();

            // 🎯 CALCULATE TOTALS: Crucial for infinite scroll visibility
            $options = new UpdateOptions(
                includeRead: ! $this->showUnreadOnly,
                sourceType: $this->type ?? 'all'
            );

            $this->totalCount = $queryService->forMode($userId, $this->mode, $options)->count();
            $this->lastPage = (int) ceil($this->totalCount / $this->perPage);

            // 🚀 STATE RESTORATION: Use the current page from URL to load all items up to that point
            // If we are on page 4, we need to load 4 * perPage items.
            $effectivePage = $this->page;
            $limit = $effectivePage * $this->perPage;
            $raw = $this->loadUpdates(1, $limit);

            $user = Auth::user();
            $tz = $user?->timezone ?? 'UTC';
            $stripEmojis = $user?->preferences['appearance']['strip_emojis'] ?? false;

            $this->updates = $raw
                ->map(fn ($u) => is_array($u) ? $u : UpdateDTO::fromModel($u, null, $tz, $stripEmojis)->toLeanArray())
                ->toArray();

            $this->preloadSourceAvatar();
        } catch (\Throwable $e) {
            $this->handleException($e, 'Load initial updates');
            $this->hasError = true;
            $this->errorMessage = 'Failed to load updates';
            $this->updates = [];
        } finally {
            $this->isLoading = false;
            $this->dispatch('initial-updates-loaded', hasUpdates: count($this->updates) > 0);
            $this->syncDeepLinkMetadata();
        }
    }

    /**
     * Syncs the current deep-linked update's metadata (hasNext, hasPrev)
     * with the freshly loaded updates list.
     */
    protected function syncDeepLinkMetadata(): void
    {
        $targetId = $this->initialDeepLinkId;

        if (! $targetId || empty($this->updates)) {
            return;
        }

        $allPublicIds = array_column($this->updates, 'public_id');
        $allIds = array_column($this->updates, 'id');

        // Try finding by publicId first, then by database ID
        $flat = $this->getFlattenedUpdates();
        $index = $flat->search(fn ($u) => ($u['public_id'] ?? null) == $targetId || ($u['id'] ?? null) == $targetId);

        if ($index !== false) {
            $this->currentIndex = (int) $index;
            $this->update_item = $flat[$index]; // Sync the actual item properties

            // 🚀 Sync stable IDs for immediate navigation
            $this->navigationIds = $flat->pluck('id')->map(fn ($id) => (int) $id)->toArray();

            $this->dispatch(
                'ui.stack.sync-metadata',
                publicId: $flat[$this->currentIndex]['public_id'] ?? $targetId,
                hasNext: $this->currentIndex < $flat->count() - 1,
                hasPrev: $this->currentIndex > 0,
                formatted_date: $flat[$this->currentIndex]['formatted_date'] ?? null
            );
        }
    }

    protected function loadSourceMetrics(): void
    {
        if ($this->sourceMetrics !== null) {
            return;
        }

        $result = $this->metricsAggregator->aggregate(auth()->user());
        $this->sourceMetrics = $result['sources'] ?? collect();
    }

    protected function resolveMetricsForSource(int $sourceId): array
    {
        return $this->resolveSourceMetrics($sourceId);
    }

    /**
     * ---------------------------
     *  LOAD MORE (Infinite Scroll)
     * ---------------------------
     */
    public function loadMore(): void
    {
        $targetPage = $this->page + 1;

        if ($targetPage > $this->lastPage || $this->isLoading) {
            return;
        }

        if ($this->isProcessing) {
            return;
        }

        // Prevent duplicate requests for the same page.
        if ($this->currentlyLoadingPage === $targetPage) {
            return;
        }

        $this->isLoading = true;
        $this->currentlyLoadingPage = $targetPage;

        try {
            $newItems = $this->loadUpdates($targetPage, $this->perPage);

            $user = Auth::user();
            $tz = $user?->timezone ?? 'UTC';
            $stripEmojis = $user?->preferences['appearance']['strip_emojis'] ?? false;

            $mapped = $newItems->map(function ($u) use ($tz, $stripEmojis) {
                $base = is_array($u) ? $u : (
                    $u instanceof UpdateDTO ? $u->toLeanArray() : UpdateDTO::fromModel($u, null, $tz, $stripEmojis)->toLeanArray()
                );

                return array_merge($base, [
                    'is_new' => true,
                ]);
            })->toArray();

            $this->updates = collect([...$this->updates, ...$mapped])->unique('id')->values()->toArray();
            $this->page = $targetPage;
            $this->flattenedCache = null;

            Log::info('[loadMore] Items appended immediately. Page now: '.$this->page);
            $this->dispatch('items-loaded');

        } catch (\Throwable $e) {
            Log::error('[loadMore] Exception caught!', ['msg' => $e->getMessage()]);

            $this->handleException($e, 'loadMore failed', [
                'page' => $this->page,
                'perPage' => $this->perPage,
            ]);

            $this->dispatch('load-error', message: $e->getMessage());
        } finally {
            $this->isLoading = false;
            $this->currentlyLoadingPage = null;
        }
    }

    /**
     * 🔄 Re-synchronizes the master 'updates' array when the viewer closes.
     * This is critical for updating 'read' status and maintaining list position.
     */
    #[On('deep-link-viewer-closed')]
    public function refreshUpdateCollections(): void
    {
        if (method_exists($this, 'loadFeeds')) {
            $this->loadFeeds();
        } else {
            $this->loadInitialUpdates();
        }

        $this->dispatch('items-loaded');
    }

    protected function getUpdateTimestamp($update): ?Carbon
    {
        // 🧠 Handle Burst items (grouped updates)
        if (isset($update['type']) && $update['type'] === 'burst') {
            return isset($update['latest_timestamp']) ? Carbon::parse($update['latest_timestamp']) : null;
        }

        // Default to 'sent_at'
        $tsStr = $update['sent_at'] ?? null;
        if (! $tsStr) {
            return null;
        }

        try {
            return Carbon::parse($tsStr);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * ------------------------------------------------------
     *  PRELOAD FAVICONS (TEK QUERY)
     * ------------------------------------------------------
     */
    protected function preloadSourceAvatar(): void
    {
        $domains = $this->getAllDomainsFromUpdates();

        if (! empty($domains)) {
            Avatar::preloadFavicons($domains);
        }
    }

    protected function getAllDomainsFromUpdates(): array
    {
        $domains = [];

        foreach ($this->updates as $u) {
            if (! empty($u['primary_domain'])) {
                $domains[] = $u['primary_domain'];
            }
        }

        if (is_array($this->update_item) && ! empty($this->update_item['primary_domain'])) {
            $domains[] = $this->update_item['primary_domain'];
        }

        return array_values(array_unique($domains));
    }

    public function selectListItem(int|string $id, ?string $section = null, bool $fromClient = false): void
    {
        // Do not drop or overwrite read state due to loadMore when the client already opened the layer.
        if (! $fromClient && ($this->isLoading || $this->currentlyLoadingPage)) {
            return;
        }

        if (! $fromClient && $this->isProcessing) {
            return;
        }

        if ($fromClient) {
            // Reader is already open; skip re-rendering the list to avoid a DOM morph.
            $this->skipRender();
        }

        $this->isProcessing = true;
        $this->activeSection = $section;

        try {
            $selected = $this->handleUpdateSelection((int) $id);

            if (! $selected) {
                $this->isProcessing = false;
                if ($fromClient) {
                    $this->dispatch('ui.stack.selection-failed', id: (int) $id);
                }

                return;
            }

            // 🎯 SMART NAVIGATION INIT:
            // Capture the current IDs to prevent list-shift issues during navigation
            $flat = method_exists($this, 'getFlattenedUpdatesForSection')
                ? $this->getFlattenedUpdatesForSection($section)
                : $this->getFlattenedUpdates();
            $this->navigationIds = $flat->pluck('id')->map(fn ($id) => (int) $id)->toArray();
            $this->currentIndex = array_search((int) $id, $this->navigationIds);

            if ($this->currentIndex === false) {
                $this->currentIndex = -1;
            }

            $this->onItemSelected($selected, $fromClient);
        } catch (\Throwable $e) {
            Log::error('[StackViewer] Critical selection error', ['msg' => $e->getMessage()]);
            if ($fromClient) {
                $this->dispatch('ui.stack.selection-failed', id: (int) $id);
            }
        } finally {
            $this->isProcessing = false;
        }
    }

    protected function onItemSelected($item, bool $fromClient = false)
    {
        $this->dispatchViewerEvent($item, false, null, $fromClient);
    }

    protected function onItemNavigated($item, $direction)
    {
        $this->dispatchViewerEvent($item, true, $direction);
    }

    protected function dispatchViewerEvent($item, $isNavigation = false, ?string $direction = null, bool $fromClient = false)
    {
        if (! $item) {
            $this->isProcessing = false;

            return;
        }

        $id = $item['id'];
        $publicId = $item['public_id'];

        $isSaved = $item['is_saved'] ?? ($item['saved_at'] !== null);

        $sourceId = $item['source']['id'] ?? null;
        $source = $sourceId ? Source::withUserSettings(auth()->id())->find($sourceId) : null;

        if (! $source) {
            $this->isProcessing = false;
            Log::warning('[dispatchViewerEvent] Source not found', ['source_id' => $sourceId]);

            return;
        }

        $userSetting = $source->userSettings->first();
        $isSourceFavorited = $source->is_favorited;
        $isSourceDisabled = $userSetting?->status === 'disabled';
        $isSourceWatched = $userSetting?->watchlist_type !== null;
        $avatarUrl = $source->avatar_url;

        $context = $this->config['collectionItemType'] ?? 'updates';

        $flat = method_exists($this, 'getFlattenedUpdatesForSection')
            ? $this->getFlattenedUpdatesForSection($this->activeSection)
            : $this->getFlattenedUpdates();
        $currentFlatIndex = $this->findCurrentIndexInFlattened($id, $this->activeSection);

        $formattedDate = $item['formatted_date'] ?? null;

        $payload = SourcePayloadBuilder::build($source->id, [
            'type' => 'iframe',
            'title' => $item['subject'],
            'id' => $id,
            'publicId' => $publicId,
            'formatted_date' => $formattedDate,
            'sourceType' => $item['source_type'] ?? 'email',
            'context' => $context,
            'url' => EmailRenderUrl::generate($publicId, auth()->id()),
            'originalUrl' => OriginalUrl::forPublicId($publicId),
            'isSaved' => $isSaved,
            'isNavigation' => $isNavigation,
            'direction' => $direction,
            'hasPrev' => $currentFlatIndex > 0,
            'hasNext' => $currentFlatIndex < $flat->count() - 1,
            'section' => $this->activeSection ?? null,
        ]);

        if ($fromClient) {
            // Client layer is already open; sync metadata instead of opening a second layer.
            $this->dispatch('ui.stack.sync-metadata', $payload);
        } else {
            $this->dispatch('ui.stack.push', $payload);
        }

        $this->isProcessing = false;
    }

    /**
     * ------------------------------------------------------
     *  VIEWER NEXT/BACK
     * ------------------------------------------------------
     */

    /**
     * Returns a flattened list of all updates (expanding bursts) in visual order.
     * This is used for Next/Back navigation in the Viewer.
     */
    protected ?Collection $flattenedCache = null;

    protected function getFlattenedUpdates(): Collection
    {
        if ($this->flattenedCache) {
            return $this->flattenedCache;
        }

        $flat = collect();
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

        $uniqueFlat = $flat->filter(function ($item) {
            return ($item['id'] ?? 0) > 0;
        })->unique('id')->values();

        $this->flattenedCache = $uniqueFlat;

        return $uniqueFlat;
    }

    protected function findCurrentIndexInFlattened(int $id, ?string $section = null): ?int
    {
        $flat = method_exists($this, 'getFlattenedUpdatesForSection')
            ? $this->getFlattenedUpdatesForSection($section ?? $this->activeSection)
            : $this->getFlattenedUpdates();
        $index = $flat->search(fn ($u) => $u['id'] == $id);

        return $index !== false ? (int) $index : null;
    }

    #[On('viewer-next')]
    public function viewerNext($context = null, $section = null, $currentId = 0, $payload = []): void
    {
        $start = microtime(true);

        // Normalize target context from Livewire event payload
        $targetContext = is_array($context) ? ($context['context'] ?? null) : ($context ?? $payload['context'] ?? null);
        $activeSection = is_array($context) ? ($context['section'] ?? null) : $section;
        $frontendCurrentId = is_array($context) ? (int) ($context['currentId'] ?? 0) : (int) $currentId;
        $myContext = $this->config['collectionItemType'] ?? 'updates';

        Log::debug('[viewerNext] Method Entered', [
            'targetContext' => $targetContext,
            'myContext' => $myContext,
            'isProcessing' => $this->isProcessing,
            'rawContext' => $context,
        ]);

        if ($this->isProcessing) {
            $this->dispatch('ui.stack.unlock');

            return;
        }

        if (! $targetContext || $targetContext !== $myContext) {
            return;
        }

        $this->isProcessing = true;

        // PREVENT SESSION LOCKING: Release session so Iframe requests can run in parallel
        if (session()->isStarted()) {
            session()->save();
        }

        $t1 = microtime(true);

        // Ensure we have a stable list of IDs for navigation
        $hasInvalidIds = ! empty($this->navigationIds) && in_array(0, $this->navigationIds, true);

        if (empty($this->navigationIds) || $hasInvalidIds) {
            $flat = method_exists($this, 'getFlattenedUpdatesForSection')
                ? $this->getFlattenedUpdatesForSection($activeSection ?? $this->activeSection)
                : $this->getFlattenedUpdates();

            $this->navigationIds = $flat->map(function ($u) {
                return (int) ($u['id'] ?? 0);
            })->filter(fn ($id) => $id > 0)->values()->toArray();
        }

        // 🔥 ALWAYS use the frontend's currentId as the source of truth if available
        $foundIndex = false;
        if ($frontendCurrentId > 0) {
            $foundIndex = array_search($frontendCurrentId, $this->navigationIds);

            // Deep Link Fallback: if we didn't find it, scan other sections
            if ($foundIndex === false && method_exists($this, 'getFlattenedUpdatesForSection')) {
                $allSections = ['spotlight', 'watchlist', 'updates'];
                foreach ($allSections as $sec) {
                    if ($sec === ($activeSection ?? $this->activeSection)) {
                        continue;
                    }

                    $secFlat = $this->getFlattenedUpdatesForSection($sec);
                    $secFoundIndex = $secFlat->search(fn ($u) => $u['id'] == $frontendCurrentId);

                    if ($secFoundIndex !== false) {
                        $this->activeSection = $sec;
                        $this->navigationIds = $secFlat->map(fn ($u) => (int) ($u['id'] ?? 0))->filter(fn ($id) => $id > 0)->values()->toArray();
                        $foundIndex = $secFoundIndex;
                        break;
                    }
                }
            }

            if ($foundIndex !== false) {
                $this->currentIndex = $foundIndex;
            }
        } elseif ($this->update_item) {
            $currentId = (int) ($this->update_item['id'] ?? 0);
            $this->currentIndex = array_search($currentId, $this->navigationIds);
        }

        $count = count($this->navigationIds);

        if ($this->currentIndex !== false && $this->currentIndex !== -1 && $this->currentIndex < $count - 1) {
            $nextIndex = $this->currentIndex + 1;
            $nextId = $this->navigationIds[$nextIndex];

            if ($next = $this->handleUpdateSelection((int) $nextId)) {
                $this->currentIndex = $nextIndex;
                $this->update_item = $next; // 🚀 SYNC CURRENT ITEM ON SERVER
                $this->onItemNavigated($next, 'next');
                $this->isProcessing = false;
                $this->skipRender();
            } else {
                $this->isProcessing = false;
                $this->dispatch('ui.stack.unlock');
            }
        } else {
            $this->isProcessing = false;
            $this->dispatch('ui.stack.unlock');
        }
    }

    #[On('viewer-prev')]
    public function viewerPrev($context = null, $section = null, $currentId = 0, $payload = []): void
    {
        $start = microtime(true);

        // Normalize target context from Livewire event payload
        $targetContext = is_array($context) ? ($context['context'] ?? null) : ($context ?? $payload['context'] ?? null);
        $activeSection = is_array($context) ? ($context['section'] ?? null) : $section;
        $frontendCurrentId = is_array($context) ? (int) ($context['currentId'] ?? 0) : (int) $currentId;
        $myContext = $this->config['collectionItemType'] ?? 'updates';

        Log::debug('[viewerPrev] Method Entered', [
            'targetContext' => $targetContext,
            'myContext' => $myContext,
            'isProcessing' => $this->isProcessing,
            'rawContext' => $context,
        ]);

        if ($this->isProcessing) {
            $this->dispatch('ui.stack.unlock');

            return;
        }

        if (! $targetContext || $targetContext !== $myContext) {
            return;
        }

        $this->isProcessing = true;

        // PREVENT SESSION LOCKING: Release session so Iframe requests can run in parallel
        if (session()->isStarted()) {
            session()->save();
        }

        // Ensure we have a stable list of IDs for navigation
        $hasInvalidIds = ! empty($this->navigationIds) && in_array(0, $this->navigationIds, true);

        if (empty($this->navigationIds) || $hasInvalidIds) {
            $flat = method_exists($this, 'getFlattenedUpdatesForSection')
                ? $this->getFlattenedUpdatesForSection($activeSection ?? $this->activeSection)
                : $this->getFlattenedUpdates();
            $this->navigationIds = $flat->map(fn ($u) => (int) ($u['id'] ?? 0))->filter(fn ($id) => $id > 0)->values()->toArray();
        }

        // Frontend's currentId always takes priority (symmetric with viewerNext).
        $foundIndex = false;
        if ($frontendCurrentId > 0) {
            $foundIndex = array_search($frontendCurrentId, $this->navigationIds);

            // Deep Link Fallback: if we didn't find it, scan other sections
            if ($foundIndex === false && method_exists($this, 'getFlattenedUpdatesForSection')) {
                $allSections = ['spotlight', 'watchlist', 'updates'];
                foreach ($allSections as $sec) {
                    if ($sec === ($activeSection ?? $this->activeSection)) {
                        continue;
                    }

                    $secFlat = $this->getFlattenedUpdatesForSection($sec);
                    $secFoundIndex = $secFlat->search(fn ($u) => $u['id'] == $frontendCurrentId);

                    if ($secFoundIndex !== false) {
                        $this->activeSection = $sec;
                        $this->navigationIds = $secFlat->map(fn ($u) => (int) ($u['id'] ?? 0))->filter(fn ($id) => $id > 0)->values()->toArray();
                        $foundIndex = $secFoundIndex;
                        break;
                    }
                }
            }

            if ($foundIndex !== false) {
                $this->currentIndex = $foundIndex;
            }
        } elseif ($this->update_item) {
            $currentId = (int) ($this->update_item['id'] ?? 0);
            $this->currentIndex = array_search($currentId, $this->navigationIds);
        }

        $count = count($this->navigationIds);

        if ($this->currentIndex !== false && $this->currentIndex > 0) {
            $prevIndex = $this->currentIndex - 1;
            $prevId = $this->navigationIds[$prevIndex];

            if ($prev = $this->handleUpdateSelection((int) $prevId)) {
                $this->currentIndex = $prevIndex;
                $this->update_item = $prev; // 🚀 SYNC CURRENT ITEM ON SERVER
                $this->onItemNavigated($prev, 'prev');
                $this->isProcessing = false;
                $this->skipRender();
            } else {
                $this->isProcessing = false;
                $this->dispatch('ui.stack.unlock');
            }
        } else {
            $this->isProcessing = false;
            $this->dispatch('ui.stack.unlock');
        }
    }

    /**
     * Enable the Today section and set its title / threshold.
     */
    protected function enableTodaySection(string $title = 'Today', int $hoursThreshold = 24): void
    {
        $this->showTodaySection = true;
        $this->todaySectionTitle = $title;
        $this->todayHoursThreshold = $hoursThreshold;
    }

    /**
     * ------------------------------------------------------
     *  EVENTS
     * ------------------------------------------------------
     */

    // #[On('ui.item.select.toggle')]
    // public function handleToggle(string $itemType, int $id, bool $checked): void
    // {
    //   $this->toggleItem($itemType, $id, $checked);
    //   $count = $this->getSelectedCount($this->config['collectionItemType']);
    //   //$selectedIds = $this->getSelected($this->config['collectionItemType']) ?? [];
    //   $this->dispatch('ui.selection.updated', count: $count);
    //   //$this->dispatch('ui.selection.sync', ids: $selectedIds);
    // }

    // public function isItemSelected(int $id): bool
    // {
    //   $selectedArray = $this->selectedItems[$this->config['collectionItemType']] ?? [];
    //   return in_array($id, $selectedArray);
    // }

    /**
     * ---------------------------
     *  BULK DELETE
     * ---------------------------
     */
    public function bulkDelete(array $ids, string $mode = 'partial', array $filters = []): void
    {
        if ($mode === 'partial' && empty($ids)) {
            return;
        }

        $result = null;

        try {
            $type = $this->config['collectionItemType'] ?? null;
            if (empty($type)) {
                throw new \Exception('[BulkDelete] Missing collectionItemType in config');
            }

            $mergedFilters = array_merge($filters, [
                'unread_only' => $this->showUnreadOnly,
            ]);

            if ($mode === 'global') {
                $mergedFilters['excluded_ids'] = $filters['excluded_ids'] ?? [];
            }

            if (($type === 'sources' || $type === 'source_updates') && property_exists($this, 'sourceId')) {
                $mergedFilters['source_id'] = $this->sourceId;
            }

            $result = $this->bulkActionService->process($type, 'delete', $ids, $mode, $mergedFilters);
        } catch (\Throwable $e) {
            $this->handleException($e, 'bulkDelete failed', [
                'ids' => $ids,
                'mode' => $mode,
                'filters' => $filters,
            ]);
            $this->dispatchFailed('Deletion failed. Please try again.', [], 'update.delete');
        } finally {
            // Ensure the UI state is reset (removes loading state)
            $this->dispatchItemsBulkActionComplete($ids);
        }

        if ($result && $result['failed'] === 0) {
            if ($mode === 'global') {
                $this->loadInitialUpdates();
            } else {
                $this->dispatchItemsRemoved($result['success_ids'] ?? $ids);
            }

            $msg = $type === 'trash'
              ? "{$result['success']} items permanently deleted"
              : "{$result['success']} items moved to trash";

            $this->dispatchCompleted($msg, [], 'update.delete.completed');
            $this->dispatch('clear-selection');
        } elseif ($result && $result['success'] > 0) {
            // Partial success
            if ($mode === 'global') {
                $this->loadInitialUpdates();
            } else {
                $this->dispatchItemsRemoved($result['success_ids']); // Remove only those that were successful
            }

            $msg = $type === 'trash'
              ? "{$result['success']} items permanently deleted, {$result['failed']} failed"
              : "{$result['success']} items moved to trash, {$result['failed']} failed";

            $this->dispatchCompleted($msg, [], 'update.delete.completed');
            $this->dispatch('clear-selection');
        }
    }

    /**
     * Empty all items in trash
     */
    public function emptyTrash(): void
    {
        if (($this->config['collectionItemType'] ?? null) !== 'trash') {
            return;
        }

        try {
            $count = $this->updateService->emptyTrash(auth()->id());

            if ($count > 0) {
                $this->loadInitialUpdates();
                $this->dispatchCompleted("{$count} items permanently deleted from trash", [], 'update.trash.empty.completed');
                $this->dispatch('clear-selection');
            } else {
                $this->dispatchInfo('Trash is already empty');
            }
        } catch (\Throwable $e) {
            $this->handleException($e, 'emptyTrash failed');
            $this->dispatchFailed('Failed to empty trash. Please try again.', [], 'update.trash');
        }
    }

    #[On('updates.sync.completed')]
    public function onSyncCompleted(int $userId, array $stats, array $affectedSourceIds): void
    {
        // Nothing for this list: skip the render. Every render makes the browser parse the
        // whole list again, and each parsed Flux tooltip keeps that copy alive.
        if ($userId !== auth()->id() || ($stats['new_updates'] ?? 0) === 0) {
            $this->skipRender();

            return;
        }

        $this->handleSyncCompleted($userId, $stats, $affectedSourceIds);
    }

    public function handleSyncCompleted(int $userId, array $stats, array $affectedSourceIds)
    {

        if (
            empty($affectedSourceIds) ||
            ! in_array($this->sourceId, $affectedSourceIds, true)
        ) {
            $this->skipRender();

            return;
        }

        if (($stats['new_updates'] ?? 0) === 0) {
            $this->skipRender();

            return;
        }

        $this->prependNewUpdates();
    }

    protected function getPrependQueryContext(): array
    {
        return [];
    }

    public function prependNewUpdates(): void
    {
        if (empty($this->updates)) {
            return;
        }

        Log::info('✅ [Sync] emails prepending');

        try {
            $topId = collect($this->updates)->max('id');

            if (! $topId) {
                return;
            }

            $new = $this->updateService->getUpdatesAfterId(
                userId: auth()->id(),
                lastId: $topId,
                limit: 10
            );

            if ($new->isEmpty()) {
                return;
            }

            Log::info('📥 [Updates] New updates prepended', [
                'user_id' => auth()->id(),
                'context' => $this->getPrependQueryContext(),
                'count' => $new->count(),
                'ids' => $new->pluck('id')->take(5)->all(),
                'after_id' => $topId,
            ]);

            $existingIds = collect($this->updates)->pluck('id')->all();

            $user = Auth::user();
            $tz = $user?->timezone ?? 'UTC';
            $stripEmojis = $user?->preferences['appearance']['strip_emojis'] ?? false;

            $mapped = $new
                ->map(fn (ExtractedEmail $u) => array_merge(
                    UpdateDTO::fromModel($u, null, $tz, $stripEmojis)->toLeanArray(),
                    ['is_new' => true]
                ))
                ->reject(fn ($u) => in_array($u['id'], $existingIds, true))
                ->values()
                ->toArray();

            if (empty($mapped)) {
                return;
            }

            $this->updates = array_merge($mapped, $this->updates);

            $this->flattenedCache = null;

            $this->dispatch('updates-prepended', count: count($mapped));
        } catch (\Throwable $e) {
            $this->handleException($e, 'prependNewUpdates');
        }
    }

    /**
     * ------------------------------------------------------
     *  RENDER WRAPPER
     * ------------------------------------------------------
     */
    public function renderWithInfiniteScroll(string $view, array $data = []): mixed
    {
        return view($view, array_merge($data, [
            'infiniteScrollEnabled' => $this->lastPage > 1,
        ]));
    }

    #[On('mark-all-as-read')]
    public function markAllAsRead(bool $suppressToast = false, ?string $clientToastId = null): void
    {
        try {
            $userId = auth()->id();
            $count = 0;

            // Handle Source-specific marking (e.g. SourceUpdates)
            $currentSourceId = $this->sourceId ?? ($this->config['source_id'] ?? null);

            if (! empty($currentSourceId)) {
                $count = $this->updateService->markSourceAsRead($userId, $currentSourceId);
                if ($count > 0) {
                    $this->dispatch('business.source.marked_read', sourceId: $currentSourceId);
                    $this->dispatch('business.list.status.changed', action: 'items_read', ids: [], data: ['source_id' => $currentSourceId]);
                }
            }
            // Handle Collection-specific marking (e.g. UserUpdates, FavoritesLists)
            else {
                $type = $this->config['collectionItemType'] ?? null;

                if ($type === 'updates' || $type === 'unread') {
                    $count = $this->updateService->markAllAsRead($userId);
                } elseif ($type === 'favorites') {
                    $count = $this->updateService->markFavoritesAsRead($userId);
                } elseif ($type === 'watchlist') {
                    $count = $this->updateService->markWatchlistAsRead($userId);
                }

                if ($count > 0) {
                    $this->dispatch('business.list.status.changed', action: 'items_read', ids: [], data: ['type' => $type]);
                }
            }

            if ($count > 0) {
                $this->dispatchCompleted("$count updates marked as read", [], 'update.mark_read.completed', suppressToast: $suppressToast);
                $this->loadInitialUpdates();
            }
        } catch (\Throwable $e) {
            $this->dismissClientToast($clientToastId);
            $this->handleException($e, 'markAllAsRead failed');
        }
    }

    /**
     * Helper to convert date to target timezone safely
     */
    protected function convertToTz($date, string $tz): ?Carbon
    {
        if (! $date) {
            return null;
        }

        if ($date instanceof Carbon) {
            return $date->timezone($tz);
        }

        if (is_string($date)) {
            try {
                return Carbon::parse($date)->timezone($tz);
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }
}
