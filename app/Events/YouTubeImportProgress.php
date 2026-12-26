<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class YouTubeImportProgress implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $userId;

    public string $status;

    public int $currentCount;

    public int $totalCount;

    /**
     * Create a new event instance.
     */
    public function __construct(int $userId, string $status, int $currentCount, int $totalCount = 0)
    {
        $this->userId = $userId;
        $this->status = $status;
        $this->currentCount = $currentCount;
        $this->totalCount = $totalCount;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('integrations.'.$this->userId),
        ];
    }
}
