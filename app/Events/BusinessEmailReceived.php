<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class BusinessEmailReceived implements ShouldBroadcastNow
{
    use SerializesModels;

    public function __construct(
        public int $emailId,
        public int $sourceId,
        public int $userId,
        public ?string $context = null
    ) {}

    public function broadcastOn(): Channel
    {
        return new PrivateChannel("sources.{$this->userId}");
    }

    public function broadcastAs(): string
    {
        return 'business.email.received';
    }

    public function broadcastWith(): array
    {
        return [
            'email_id' => $this->emailId,
            'source_id' => $this->sourceId,
            'user_id' => $this->userId,
            'context' => $this->context,
            'timestamp' => now()->toISOString(),
            'action' => 'new_update_received',
        ];
    }
}
