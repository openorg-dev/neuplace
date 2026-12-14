<?php

declare(strict_types=1);

namespace App\Enums;

enum IntegrationProblem
{
    /** Google no longer accepts the stored grant. */
    case ConnectionLost;

    /** The grant works but does not cover this provider. */
    case PermissionMissing;

    /** The last import or sync failed for good. */
    case Failed;

    public function label(): string
    {
        return match ($this) {
            self::ConnectionLost => 'Connection lost',
            self::PermissionMissing => 'Permission needed',
            self::Failed => 'Connection failed',
        };
    }

    public function description(string $provider): string
    {
        $isYouTube = $provider === 'youtube';

        return match ($this) {
            self::ConnectionLost => $isYouTube
                ? 'Google ended the connection. Reconnect to keep your channels up to date.'
                : 'Google ended the connection. Reconnect to keep receiving new emails.',
            self::PermissionMissing => $isYouTube
                ? 'Neuplace no longer has permission to read your YouTube subscriptions. Reconnect to keep your channels up to date.'
                : 'Neuplace no longer has permission to read your emails. Reconnect to keep receiving them.',
            self::Failed => $isYouTube
                ? 'Your YouTube subscriptions could not be imported. Reconnect to try again.'
                : 'Your emails could not be synced. Reconnect to try again.',
        };
    }
}
