<?php

namespace App\Livewire\Sources;

use App\Constants\UpdateAction;
// ... (rest of uses)
use App\Domain\Sources\DTO\SourceDTO;
use App\Models\Source;
use App\Services\SourceInsightsService;
use App\Services\SourceService;
use App\Services\UpdateService;
use App\Services\UserSourceSettingService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\Updates\ResolvesSourceMetrics;
use Illuminate\Support\Facades\Cookie;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Index extends Component
{
    use DispatchableNotifications, HasListActions, ResolvesSourceMetrics;

    // Array mimarisi
    public array $sources = [];

    public array $segmentCounts = [];

    protected string $sourceType = 'source_index';

    public array $initialCounts = [];

    public bool $showDisabledSources;

    public int $page = 1;

    public int $lastPage = 1;

    public int $perPage = 20;

    public bool $isLoading = false;

    public bool $hasError = false;

    public int $totalCount = 0;

    protected SourceService $sourceService;

    protected SourceInsightsService $insightsService;

    protected UserSourceSettingService $settingService;

    public function boot(
        SourceService $sourceService,
        UserSourceSettingService $settingService
    ): void {
        $this->sourceService = $sourceService;
        $this->settingService = $settingService;
    }

    #[Computed]
    public function activeTags(): array
    {
        return app(UpdateService::class)->activeTagsForUser(auth()->user());
    }

    #[Computed]
    public function tagCount(): int
    {
        return app(UpdateService::class)->countTagsForUser(auth()->user());
    }

    public function mount(): void
    {
        $this->showDisabledSources = filter_var(Cookie::get('showDisabledSources', 'true'), FILTER_VALIDATE_BOOLEAN);

        $this->loadInitialSources();
    }

    protected function loadInitialSources(): void
    {
        $userId = auth()->id();

        $paginator = $this->getPaginator(
            $this->page,
            $this->perPage
        );

        $sourcesCollection = collect($paginator->items());
        $sourceIds = $sourcesCollection->pluck('id')->toArray();

        // 🚀 Optimize: Resolve metrics in bulk for the entire page
        $allMetrics = $this->bulkResolveSourceMetrics($sourceIds, false);

        // ARRAY NORMALIZATION & METRICS
        $this->sources = $sourcesCollection->map(function ($s) use ($allMetrics) {
            $metrics = $allMetrics[$s->id] ?? [
                'read_rate' => 0,
                'engagement_rate' => 0,
                'monthly_volume' => 0,
                'today_count' => 0,
                'unread_count' => 0,
            ];

            return SourceDTO::fromModel($s, $metrics)->toArray();
        })->toArray();

        $this->lastPage = $paginator->lastPage();
        $this->totalCount = $paginator->total();
        $this->segmentCounts = $this->sourceService->getSegmentCounts($userId);

        $this->syncCountsFromArray($this->sources);
    }

    /**
     * -----------------------------------------------
     * RESET HELPERS
     * -----------------------------------------------
     */
    protected function resetPageAndSources(): void
    {
        $this->page = 1;
        $this->sources = [];
    }

    protected function getPaginator(int $page, int $perPage, array $excludeIds = [])
    {
        $userId = auth()->id();
        $statusFilter = $this->showDisabledSources ? null : 'active';

        $paginator = $this->sourceService->getUserSourcesWithPagination(
            $userId,
            $page,
            $perPage,
            $statusFilter,
            $excludeIds
        );

        return $paginator;
    }

    /**
     * -----------------------------------------------
     * LOAD MORE (INFINITE SCROLL)
     * -----------------------------------------------
     */
    #[On('load-more')]
    public function loadMore(): void
    {
        if ($this->isLoading || $this->page >= $this->lastPage) {
            return;
        }

        $this->isLoading = true;

        try {
            $nextPage = $this->page + 1;

            // Exclude spotlight and already loaded sources to prevent dupes
            $loadedIds = array_column($this->sources, 'id');
            $excludeIds = array_unique($loadedIds);

            $paginator = $this->getPaginator(
                $nextPage,
                $this->perPage,
                $excludeIds
            );

            $sourcesCollection = collect($paginator->items());
            $sourceIds = $sourcesCollection->pluck('id')->toArray();

            // 🚀 Optimize: Resolve metrics in bulk for the next page
            $allMetrics = $this->bulkResolveSourceMetrics($sourceIds, false);

            $newSourcesNormalized = $sourcesCollection->map(function ($s) use ($allMetrics) {
                $metrics = $allMetrics[$s->id] ?? [
                    'read_rate' => 0,
                    'engagement_rate' => 0,
                    'monthly_volume' => 0,
                    'today_count' => 0,
                    'unread_count' => 0,
                ];

                // 'appended' triggers the row entrance animation (unlike 'is_new' for newly added sources).
                return array_merge(SourceDTO::fromModel($s, $metrics)->toArray(), ['appended' => true]);
            })->toArray();

            $this->sources = array_merge($this->sources, $newSourcesNormalized);

            $this->page = $nextPage;
            $this->lastPage = $paginator->lastPage();
            $this->totalCount = $paginator->total();

            $this->syncCountsFromArray($newSourcesNormalized);

            $this->dispatch('items-loaded');
        } catch (\Throwable $e) {
            $this->hasError = true;
            logger()->error('Infinite scroll error: '.$e->getMessage());
            $this->dispatch('load-error', message: 'Failed to load more sources.');
        } finally {
            $this->isLoading = false;
        }
    }

    /**
     * -----------------------------------------------
     * COUNTS SYNC (ARRAY)
     * -----------------------------------------------
     */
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

        $this->dispatch(
            'ui.init.source.counts',
            counts: $this->initialCounts
        );
    }

    /**
     * -----------------------------------------------
     * FILTER UPDATED (MUTED)
     * -----------------------------------------------
     */
    #[On('ui.source.filter.updated')]
    public function handleMutedFilterUpdate($showDisabledSources): void
    {
        $this->resetPageAndSources();
        $this->showDisabledSources = filter_var($showDisabledSources, FILTER_VALIDATE_BOOLEAN);
        $this->loadInitialSources();
    }

    /**
     * -----------------------------------------------
     * STATUS CHANGE LISTENER (SYNC)
     * -----------------------------------------------
     * Listen for status changes from other components (e.g., Sidebar)
     * and update the local sources array to maintain UI sync.
     */
    #[On('business.list.status.changed')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function handleStatusChange(string $action = '', array $ids = [], array $data = [], ?int $sourceId = null): void
    {
        // Global Refresh / Add events should trigger a full reload
        if ($action === \App\Constants\ListAction::LIST_REFRESHED) {
            $this->loadInitialSources();

            return;
        }

        $changed = false;
        $targetSourceId = $sourceId ?? ($data['source_id'] ?? ($data['sourceId'] ?? null));

        $lists = [&$this->sources];

        foreach ($lists as &$list) {
            foreach ($list as &$source) {
                $isSpotlight = isset($source['source']) && isset($source['source']['id']);
                $currentId = $isSpotlight ? ($source['source']['id'] ?? null) : ($source['id'] ?? null);
                $isTarget = false;

                if (in_array($currentId, $ids) || ($targetSourceId && $currentId == $targetSourceId)) {
                    $isTarget = true;
                }

                if ($isTarget) {
                    $target = &$source;
                    if ($isSpotlight) {
                        $target = &$source['source'];
                    }

                    if ($action === \App\Constants\ListAction::ITEMS_DISABLE_TOGGLED && (isset($data['isDisabled']) || isset($data['isSourceDisabled']))) {
                        $target['is_disabled'] = (bool) ($data['isDisabled'] ?? $data['isSourceDisabled']);
                        $changed = true;
                    }

                    if ($action === \App\Constants\ListAction::ITEMS_FAVORITE_TOGGLED && isset($data['isFavorite'])) {
                        $target['is_favorite'] = (bool) $data['isFavorite'];
                        $changed = true;
                    }

                    if ($action === \App\Constants\ListAction::ITEMS_WATCHLIST_TOGGLED && (isset($data['isWatchlistActive']) || isset($data['isWatched']))) {
                        $target['watchlist_type'] = ($data['isWatchlistActive'] ?? $data['isWatched']) ? 'all' : null;
                        $changed = true;
                    }

                    if ($action === UpdateAction::ITEMS_READ) {
                        if (empty($ids)) {
                            $target['unread_count'] = 0;
                        } else {
                            $target['unread_count'] = max(0, ($target['unread_count'] ?? 0) - count($ids));
                        }
                        $changed = true;
                    }

                    if ($action === UpdateAction::ITEM_ENGAGED) {
                        $target['engaged_count'] = ($target['engaged_count'] ?? 0) + 1;
                        $changed = true;
                    }

                    if ($action === \App\Constants\ListAction::ITEMS_REMOVED) {
                        $changed = true;
                        // Mark for removal from the list after the loop
                        $source['__removed'] = true;
                    }

                    if (! $action && $targetSourceId) {
                        $target['unread_count'] = 0;
                        $changed = true;
                    }
                }
            }

            // Perform the actual removal from the source array
            $removedCount = count(array_filter($list, fn ($s) => $s['__removed'] ?? false));
            $this->totalCount = max(0, $this->totalCount - $removedCount);

            $list = array_filter($list, fn ($s) => ! ($s['__removed'] ?? false));
            $list = array_values($list); // Re-index for JSON consistency
        }

        if ($changed) {
            $this->syncCountsFromArray($this->sources);
        }
    }

    /**
     * Resolves the layout based on route defaults.
     */
    protected function resolveLayout(): string
    {
        $layoutMode = request()->route()?->defaults['layout'] ?? 'app';

        return "components.layouts.$layoutMode";
    }

    public function render()
    {
        return view('livewire.sources.index', [
            'infiniteScrollEnabled' => $this->lastPage > 1,
        ])->layout($this->resolveLayout());
    }
}
