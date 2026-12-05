<?php

namespace App\Events\Cache;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class UpdatesRead implements ShouldDispatchAfterCommit, UserCacheEvent
{
    use Dispatchable;

    public function __construct(
        public readonly int $userId,
        public readonly string $scope = 'all',
    ) {}

    public function userId(): int
    {
        return $this->userId;
    }
}
