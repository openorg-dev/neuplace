<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GmailInitialProcessUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $userId;

    public $status;

    public $message;

    public $progress;

    public $total;

    public function __construct($userId, $status, $message = null, $progress = 0, $total = 0)
    {
        $this->userId = $userId;
        $this->status = $status;
        $this->message = $message;
        $this->progress = $progress;
        $this->total = $total;
    }

    public function broadcastOn()
    {
        return new PrivateChannel('integrations.'.$this->userId);
    }

    public function broadcastAs()
    {
        return 'integration.gmail.init.updated';
    }

    public function broadcastWith()
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
            'progress' => $this->progress,
            'total' => $this->total,
        ];
    }
}
