<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class YouTubeImportCompleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $userId;

    public int $totalImported;

    public int $totalActive;

    /**
     * Create a new event instance.
     */
    public function __construct(int $userId, int $totalImported, int $totalActive)
    {
        $this->userId = $userId;
        $this->totalImported = $totalImported;
        $this->totalActive = $totalActive;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("integrations.{$this->userId}"),
        ];
    }
}
