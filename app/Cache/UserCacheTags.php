<?php

namespace App\Cache;

final class UserCacheTags
{
    /**
     * Build the tag set shared by cache writes and invalidation.
     *
     * @return array<int, string>
     */
    public static function for(int $userId, string $group): array
    {
        return [
            self::userTag($userId),
            self::groupTag($userId, $group),
        ];
    }

    public static function userTag(int $userId): string
    {
        return "user:{$userId}";
    }

    public static function groupTag(int $userId, string $group): string
    {
        return "user:{$userId}:{$group}";
    }
}
