<?php

namespace App\Constants;

class ListAction
{
    const ITEMS_REMOVED = 'items_removed';

    // UNUSED
    // const ITEMS_ADDED = 'items_added';
    // UNUSED
    // const ITEMS_UPDATED = 'items_updated';

    const ITEMS_DISABLE_TOGGLED = 'items_mute_toggled';

    const ITEMS_PIN_TOGGLED = 'items_pin_toggled';

    const ITEMS_FAVORITE_TOGGLED = 'items_favorite_toggled';

    const ITEMS_WATCHLIST_TOGGLED = 'items_watchlist_toggled';

    // Moved to UpdateAction
    // const ITEMS_SAVE_TOGGLED='items_save_toggled';

    const SELECTION_CLEARED = 'selection_cleared';

    const LIST_REFRESHED = 'list_refreshed';

    // Moved to UpdateAction
    // const ITEMS_READ = 'list_items_read';

    // UNUSED
    // const ITEMS_ARCHIVED = 'items_archived';

    // removed added META
    // UNUSED
    // const ITEMS_DOMAIN_CHANGED = 'items_domain_changed';

    // UNUSED
    // const DOMAIN_UPDATED = 'domain_updated';

    const ITEMS_BULK_ACTION_COMPLETE = 'items_bulk_action_complete';

    const ITEMS_META_UPDATED = 'items_meta_updated';

    const ITEM_MUTED = 'item_muted';

    public static function all(): array
    {
        return [
            self::ITEMS_REMOVED,
            // self::ITEMS_ADDED,
            // self::ITEMS_UPDATED,
            // self::ITEMS_MUTED,
            // self::ITEMS_UNMUTED,
            self::ITEMS_DISABLE_TOGGLED,
            self::ITEMS_PIN_TOGGLED,
            self::ITEMS_FAVORITE_TOGGLED,
            self::ITEMS_WATCHLIST_TOGGLED,
            // self::ITEMS_REMINDER_TOGGLED,
            self::SELECTION_CLEARED,
            self::LIST_REFRESHED,
            // self::ITEMS_READ,
            // self::ITEMS_ARCHIVED,
            // self::ITEMS_DOMAIN_CHANGED,
            // self::ITEM_MUTED,
            self::ITEMS_META_UPDATED,
            // self::DOMAIN_UPDATED,
            self::ITEMS_BULK_ACTION_COMPLETE,
        ];
    }

    public static function label(string $action): string
    {
        $labels = [
            self::ITEMS_REMOVED => 'Items Removed',
            // self::ITEMS_ADDED => 'Items Added',
            // self::ITEMS_UPDATED => 'Items Updated',
            // self::ITEMS_MUTED => 'Items Muted',
            // self::ITEMS_UNMUTED => 'Items Unmuted',
            self::ITEMS_DISABLE_TOGGLED => 'Mute Toggled',
            self::ITEMS_PIN_TOGGLED => 'Pin Toggled',
            self::ITEMS_FAVORITE_TOGGLED => 'Favorite Toggled',
            self::ITEMS_WATCHLIST_TOGGLED => 'Watchlist Toggled',
            // self::ITEMS_REMINDER_TOGGLED => 'Reminder Toggled',
            self::SELECTION_CLEARED => 'Selection Cleared',
            self::LIST_REFRESHED => 'List Refreshed',
            // self::ITEMS_READ => 'Items Read',
            // self::ITEMS_ARCHIVED => 'Items Archived',
            // self::ITEMS_DOMAIN_CHANGED => 'Items Domain Changed',
            // self::ITEM_MUTED => 'Item Muted',
            self::ITEMS_META_UPDATED => 'Item Meta Updated',
            // self::DOMAIN_UPDATED => 'Domain Updated',
        ];

        return $labels[$action] ?? $action;
    }
}
