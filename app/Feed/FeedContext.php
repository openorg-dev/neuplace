<?php

namespace App\Feed;

/**
 * What the caller knows that a section needs to size its list.
 */
final readonly class FeedContext
{
    public function __construct(
        public int $unreadCount = 0,
    ) {}
}
