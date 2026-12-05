<?php

namespace App\Events\Cache;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class UpdatesIngested implements ShouldDispatchAfterCommit, UserCacheEvent
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $sourceIds
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $sourceIds = [],
    ) {}

    public function userId(): int
    {
        return $this->userId;
    }
}
