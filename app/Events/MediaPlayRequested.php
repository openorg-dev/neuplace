<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Asks the user's media screen (/media, usually on another computer) to play a
 * YouTube video. Broadcast immediately: a queued hop would add visible delay.
 */
class MediaPlayRequested implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $userId, public string $videoId, public string $requestId) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'media.play';
    }

    /**
     * @return array{videoId: string, requestId: string}
     */
    public function broadcastWith(): array
    {
        return [
            'videoId' => $this->videoId,
            'requestId' => $this->requestId,
        ];
    }
}
