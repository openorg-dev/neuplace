<?php

namespace App\Constants;

class UpdateAction
{
    const ITEMS_READ = 'items_read';

    const ITEMS_ARCHIVED = 'items_archived';

    const ITEMS_UNARCHIVED = 'items_unarchived';

    const ITEMS_DELETED = 'items_deleted';

    const ITEMS_RESTORED = 'items_restored';

    const COUNTS_UPDATED = 'counts_updated';

    const ITEM_OPENED = 'item_opened';

    const ITEM_ENGAGED = 'item_engaged';

    const ITEMS_SAVE_TOGGLED = 'items_save_toggled';

    public static function affectsUpdateList(): array
    {
        return [
            self::ITEMS_READ,
            self::ITEMS_ARCHIVED,
            self::ITEMS_UNARCHIVED,
            self::ITEMS_DELETED,
            self::ITEMS_RESTORED,
        ];
    }
}

// #[On('business.update.status.changed')]
// public function refreshUpdates(string $action, array $ids, array $data): void
// {
//     if (!in_array($action, UpdateAction::affectsUpdateList(), true)) {
//         return;
//     }

//     $this->reload(false);
// }
