<?php

namespace App\Services;

use App\Contracts\Entitlements;
use App\Models\User;

class EntitlementService implements Entitlements
{
    public function canSync(User $user): bool
    {
        return true;
    }

    public function canAccessFeature(User $user, string $feature): bool
    {
        return true;
    }

    public function canUseAutoReadUpdates(User $user): bool
    {
        return true;
    }

    public function canUseMediaScreen(User $user): bool
    {
        return (bool) config('neuplace.media_screen');
    }

    public function retentionLimit(User $user, ?int $userSetting, int $maxFreeDays = 7): int
    {
        return $userSetting ?? $maxFreeDays;
    }
}
