<?php

namespace App\Events;

use App\Models\Source;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SourceUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $source;

    public $userId;

    public function __construct(int $userId, Source $source)
    {
        $this->source = $source->toArray();
        $this->userId = $userId;
    }

    public function broadcastOn()
    {
        return new PrivateChannel("sources.{$this->userId}");
    }

    public function broadcastAs()
    {
        return 'source.updated';
    }

    public function broadcastWith()
    {
        return [
            'source' => $this->source,
            'userId' => $this->userId,
        ];
    }
}
