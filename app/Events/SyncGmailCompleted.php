<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SyncGmailCompleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public int $userId,
        public array $stats = [],
        public array $affectedSourceIds = []
    ) {}

    public function broadcastOn()
    {
        return new PrivateChannel('integrations.'.$this->userId);
    }

    public function broadcastAs()
    {
        return 'integration.gmail.sync.completed';
    }
}
