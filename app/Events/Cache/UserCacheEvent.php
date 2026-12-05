<?php

namespace App\Events\Cache;

interface UserCacheEvent
{
    public function userId(): int;
}
