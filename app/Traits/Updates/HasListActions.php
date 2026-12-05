<?php

namespace App\Traits\Updates;

use App\Constants\ListAction;

trait HasListActions
{
    protected function dispatchListAction(string $action, array $ids = [], array $data = []): void
    {
        $this->dispatch(
            'business.list.status.changed',
            action: $action,
            ids: $ids,
            data: $data
        );
    }

    protected function dispatchItemsBulkActionComplete(array $ids): void
    {
        $this->dispatchListAction(ListAction::ITEMS_BULK_ACTION_COMPLETE, $ids);
    }

    protected function dispatchItemsRemoved(array $ids): void
    {
        $this->dispatchListAction(ListAction::ITEMS_REMOVED, $ids);
    }

    // protected function dispatchItemsAdded(array $ids): void
    // {
    //   $this->dispatchListAction(ListAction::ITEMS_ADDED, $ids);
    // }

    // protected function dispatchItemsReaded(array $ids, $data): void
    // {
    //   $this->dispatchListAction(ListAction::ITEMS_READ, $ids, $data);
    // }

    protected function dispatchItemsDisableToggled(array $ids): void
    {
        $this->dispatchListAction(ListAction::ITEMS_DISABLE_TOGGLED, $ids);
    }

    protected function dispatchItemsPinToggled(array $ids): void
    {
        $this->dispatchListAction(ListAction::ITEMS_PIN_TOGGLED, $ids);
    }

    protected function dispatchItemsFavoriteToggled(array $ids): void
    {
        $this->dispatchListAction(ListAction::ITEMS_FAVORITE_TOGGLED, $ids);
    }

    protected function dispatchItemsWatchlistToggled(array $ids, array $data = []): void
    {
        $this->dispatchListAction(ListAction::ITEMS_WATCHLIST_TOGGLED, $ids, $data);
    }

    // protected function dispatchItemsUpdated(array $ids, array $data = []): void
    // {
    //   $this->dispatchListAction(ListAction::ITEMS_UPDATED, $ids, $data);
    // }

    protected function dispatchItemMuted(array $ids, array $data = []): void
    {
        $this->dispatchListAction(ListAction::ITEM_MUTED, $ids, $data);
    }

    protected function dispatchItemsMetaUpdated(array $ids, array $data = []): void
    {
        $this->dispatchListAction(ListAction::ITEMS_META_UPDATED, $ids, $data);
    }

    protected function dispatchSelectionCleared(): void
    {
        $this->dispatchListAction(ListAction::SELECTION_CLEARED);
    }

    protected function dispatchListRefreshed(): void
    {
        $this->dispatchListAction(ListAction::LIST_REFRESHED);
    }
}
