<?php

namespace App\Contracts;

use App\Models\User;

interface Entitlements
{
    public function canSync(User $user): bool;

    public function canAccessFeature(User $user, string $feature): bool;

    public function canUseAutoReadUpdates(User $user): bool;

    public function canUseMediaScreen(User $user): bool;

    public function retentionLimit(User $user, ?int $userSetting, int $maxFreeDays = 7): int;
}
