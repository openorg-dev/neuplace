<?php

declare(strict_types=1);

namespace App\Livewire\Sources;

use App\Livewire\BaseSources;
use App\Services\SourceService;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

/**
 * Sidebar "Recently read" list: self-populating based on reading activity.
 */
class Recent extends BaseSources
{
    public string $sourceType = 'recent';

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

    protected function loadSources(bool $useCache = true): Collection
    {
        return $this->sourceService->getUserRecentlyReadSources(auth()->id());
    }

    #[On('rename-source')]
    public function handleRenameSource(int $sourceId, string $newName, ?string $context = null): void
    {
        if ($context !== $this->sourceType) {
            return;
        }

        $this->renameSource(
            $sourceId,
            $newName,
            fn (bool $useCache) => $this->loadInitialSources($useCache),
        );
    }

    #[On('ui.business.email.received')]
    #[On('business.list.status.changed')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshList(): void
    {
        $this->loadInitialSources(false);
    }

    public function render()
    {
        return view('livewire.sources.recent', [
            'sources' => $this->sources->values()->toArray(),
        ]);
    }
}
