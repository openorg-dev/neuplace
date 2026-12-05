<?php

namespace App\Livewire;

use App\Services\UpdateService;
use Livewire\Attributes\On;
use Livewire\Component;

class SidebarNav extends Component
{
    protected UpdateService $updateService;

    public bool $readyToLoad = false;

    public function boot(UpdateService $updateService)
    {
        $this->updateService = $updateService;
    }

    public function mount()
    {
        $this->readyToLoad = true;
        $this->loadInitialCounts();
    }

    public function loadData()
    {
        $this->loadInitialCounts();
    }

    protected function loadInitialCounts()
    {
        $userId = auth()->id();

        $favIds = $this->updateService->getFavoritesUnreadIds($userId);

        $this->dispatch(
            'ui.update.sidebar.store',
            updatesCount: $this->updateService->getUnreadCount($userId),
            savedCount: $this->updateService->getSavedCount($userId),
            totalUpdate: $this->updateService->getTotalCount($userId),
            favoritesCount: count($favIds),
            favoritesIds: $favIds
        );
    }

    #[On('business.source.marked_read')]
    #[On('business.list.status.changed')]
    public function onItemsStatusChanged($action = null, $ids = [], $data = []): void
    {
        $this->loadInitialCounts();
    }

    public function render()
    {
        return view('livewire.sidebar-nav');
    }
}
