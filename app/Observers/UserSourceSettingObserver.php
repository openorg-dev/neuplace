<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\UserSourceSetting;
use App\Services\Tagging\SourceClassificationDispatcher;

/**
 * Bridges shared source records and per-user opt-in when a subscription is created.
 *
 * Primary source-creation paths dispatch classification themselves after fetching
 * descriptions; this observer covers the remaining case where a subscription is
 * created independently.
 */
class UserSourceSettingObserver
{
    public function created(UserSourceSetting $setting): void
    {
        $source = $setting->source;

        if (! $source) {
            return;
        }

        SourceClassificationDispatcher::dispatchForNewSubscriber($source, (int) $setting->user_id);
    }
}
