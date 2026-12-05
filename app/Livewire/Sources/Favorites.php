<?php

namespace App\Livewire\Sources;

use App\Constants\ListAction;
use App\Livewire\BaseSources;
use App\Services\SourceService;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

class Favorites extends BaseSources
{
    public string $sourceType = 'favorites';

    public string $keyPrefix = '';

    public function boot(SourceService $sourceService): void
    {
        $this->sourceService = $sourceService;

        if (! isset($this->sources)) {
            $this->sources = collect();
        }
    }

    public function mount(): void
    {
        $this->loadInitialSources();
    }

    /**
     * --------------------------------
     * DATA SOURCE
     * --------------------------------
     */
    protected function loadSources(bool $useCache = true): Collection
    {
        return $this->sourceType === 'watchlist'
            ? $this->sourceService->getUserWatchedWithCounts(auth()->id(), $useCache)
            : $this->sourceService->getUserFavoritesWithCounts(auth()->id(), $useCache);
    }

    /**
     * --------------------------------
     * RELOAD (UPDATE STYLE)
     * --------------------------------
     */
    protected function reload(bool $useCache = true): void
    {
        $this->loadInitialSources($useCache);

        $this->dispatch(
            'ui.init.source.counts',
            counts: $this->counts
        );
    }

    /**
     * --------------------------------
     * EVENTS
     * --------------------------------
     */
    #[On('rename-source')]
    public function handleRenameSource(int $sourceId, string $newName, ?string $context = null): void
    {
        // Fallback for stale frontend snapshots where context might be empty
        $context = empty($context) ? $this->sourceType : $context;

        if ($context !== $this->sourceType) {
            return;
        }

        $this->renameSource(
            $sourceId,
            $newName,
            fn (bool $useCache) => $this->reload($useCache)
        );
    }

    // Empty-sidebar skeleton checks Recent, so Favorites must listen to stay in sync.
    #[On('ui.business.email.received')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshList(): void
    {
        $this->reload(false);
    }

    #[On('favorite-toggled')]
    public function handleFavoriteToggled(): void
    {
        if ($this->sourceType !== 'favorites') {
            return;
        }

        $this->reload(false);
    }

    #[On('watchlist-toggled')]
    public function handleWatchlistToggled(): void
    {
        if ($this->sourceType !== 'watchlist') {
            return;
        }

        $this->reload(false);
    }

    #[On('business.list.status.changed')]
    public function handleListStatusChanged(?string $action = null): void
    {
        if ($action === ListAction::ITEMS_FAVORITE_TOGGLED || $action === ListAction::ITEMS_PIN_TOGGLED) {
            if ($this->sourceType === 'favorites') {
                $this->reload(false);
            }

            return;
        }

        if ($action === ListAction::ITEMS_WATCHLIST_TOGGLED) {
            if ($this->sourceType === 'watchlist') {
                $this->reload(false);
            }

            return;
        }

        $this->reload(false);
    }

    /**
     * --------------------------------
     * RENDER
     * --------------------------------
     */
    public function render()
    {
        $sources = $this->sources->values()->toArray();

        return view('livewire.sources.favorites', [
            'sources' => $sources,
            'counts' => $this->counts,
            // Empty sidebar skeleton is shown only on Favorites when Recent is also empty.
            'sidebarIsEmpty' => $this->sourceType === 'favorites'
              && $sources === []
              && $this->sourceService->getUserRecentlyReadSources(auth()->id(), 1)->isEmpty(),
        ]);
    }
}
