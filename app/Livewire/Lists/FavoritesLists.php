<?php

namespace App\Livewire\Lists;

use App\Livewire\BaseUpdates;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Title;

#[Title('Favorites')]
class FavoritesLists extends BaseUpdates
{
    public function mount(): void
    {
        $this->config = [
            'todaySectionTitle' => 'What\'s new today',
            'icon' => 'lightning',
            'collectionItemType' => 'updates',
            'dataMethod' => 'getFavoriteUpdates',
            'searchMethod' => 'searchUserUpdates',
            'timestampField' => 'sent_at',
            'forceRead' => true,
            'showAvatar' => true,
            'showSenderName' => true,
        ];

        $this->enableTodaySection('What\'s new today', 24);

        parent::mount();
    }

    protected function loadUpdates(int $page, int $perPage): Collection
    {
        $paginator = $this->updateService->getFavoriteUpdates(
            userId: auth()->id(),
            page: $page,
            perPage: $perPage,
            unreadOnly: $this->showUnreadOnly
        );

        $this->lastPage = $paginator->lastPage();

        return collect($paginator->items());
    }

    /**
     * ------------------------------------------------------
     *  REAL-TIME SYNC (PREPEND)
     * ------------------------------------------------------
     */
    public function handleSyncCompleted(int $userId, array $stats, array $affectedSourceIds)
    {
        if (($stats['new_updates'] ?? 0) === 0) {
            return;
        }

        // Passing 'favorites' context lets getUpdatesAfterId filter by favorite sources in DB.
        $this->prependNewUpdates();
    }

    protected function getPrependQueryContext(): array
    {
        return [
            'type' => 'favorites',
        ];
    }

    public function render(): View
    {
        return $this->renderWithInfiniteScroll('livewire.lists.base-list', [
            'title' => 'Favorites',
            'todaySectionTitle' => 'What\'s new today',
            'icon' => 'star',
            'collectionItemType' => $this->config['collectionItemType'] ?? 'updates',
            'forceRead' => true,
            'showAvatar' => true,
            'showSenderName' => true,
            'timestampField' => 'sent_at',
        ]);
    }
}
