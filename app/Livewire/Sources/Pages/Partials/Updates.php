<?php

namespace App\Livewire\Sources\Pages\Partials;

use App\Livewire\BaseUpdates;
use App\Services\SourceService;
use Illuminate\Support\Collection;

class Updates extends BaseUpdates
{
    public ?int $sourceId = null;

    public ?array $source = null;

    public bool $updateLoading = false;

    protected $listeners = [
        'source-opened' => 'handleSourceOpened',
        'source-closed' => 'handleSourceClosed',
    ];

    protected bool $autoLoadOnMount = false;

    public function mount(?int $sourceId = null): void
    {
        $this->sourceId = $sourceId;
        // parent::mount();
    }

    public function closeActive()
    {
        $this->activeSourceId = null;
    }

    public function handleSourceOpened(int $sourceId, SourceService $sourceService): void
    {

        $this->sourceId = $sourceId;

        $this->isLoading = true;

        $source = $sourceService->getUserSourceById(
            auth()->id(),
            $sourceId
        );

        $this->source = $source
          ? [
              'id' => $source->id,
              'name' => $source->userSettings->first()?->custom_name
                ?? $source->source_name,
              'domain' => $source->userSettings->first()?->custom_domain
                ?? $source->domain,
              'avatar' => $source->avatar_url, // varsa
              'is_favorite' => (bool) $source->userSettings->first()?->is_favorite,
              'status' => $source->userSettings->first()?->status,
          ]
          : null;

        $this->loadInitialUpdates();
        // $this->dispatch('load-initial-updates');
    }

    public function handleSourceClosed(): void
    {
        $this->resetOverlayState();
    }

    protected function resetOverlayState(): void
    {
        $this->sourceId = null;
        $this->source = null;

        $this->updates = [];
        $this->page = 1;
        // $this->hasMorePages = true;

        $this->isLoading = false;
    }

    protected function loadUpdates(int $page, int $perPage): Collection
    {
        return $this->updateService->getLatestSourceUpdates(auth()->id(), $this->sourceId, 10, $this->showUnreadOnly);
    }

    // nothing to do
    public function handleSyncCompleted(int $userId, array $stats, array $affectedSourceIds) {}

    // public function render()
    // {
    //   return view('livewire.sources.pages.partials.updates');
    // }
}
