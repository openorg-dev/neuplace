<?php

namespace App\Traits\Updates;

use App\Constants\UpdateAction;

trait HasUpdateActions
{
    protected function dispatchUpdateAction(
        string $action,
        array $ids = [],
        array $data = []
    ): void {
        $this->dispatch(
            'business.update.status.changed',
            action: $action,
            ids: $ids,
            data: $data
        );
    }

    protected function dispatchItemsRead(array $ids, array $data = []): void
    {
        $this->dispatchUpdateAction(UpdateAction::ITEMS_READ, $ids, $data);
    }

    protected function dispatchItemsArchived(array $ids, array $data = []): void
    {
        $this->dispatchUpdateAction(UpdateAction::ITEMS_ARCHIVED, $ids, $data);
    }

    protected function dispatchCountsUpdated(array $data): void
    {
        $this->dispatchUpdateAction(UpdateAction::COUNTS_UPDATED, [], $data);
    }
}
