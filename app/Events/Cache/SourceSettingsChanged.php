<?php

namespace App\Events\Cache;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class SourceSettingsChanged implements ShouldDispatchAfterCommit, UserCacheEvent
{
    use Dispatchable;

    public function __construct(
        public readonly int $userId,
        public readonly ?int $sourceId = null,
    ) {}

    public function userId(): int
    {
        return $this->userId;
    }
}
