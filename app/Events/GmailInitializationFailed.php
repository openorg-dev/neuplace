<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GmailInitializationFailed implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $userId;

    public $errorMessage;

    public function __construct($userId, $errorMessage)
    {
        $this->userId = $userId;
        $this->errorMessage = $errorMessage;
        Log::debug("GmailInitializationFailed: Event instance created for user {$userId} with message: {$errorMessage}");
    }

    public function broadcastOn()
    {
        return new PrivateChannel('integrations.'.$this->userId);
    }

    public function broadcastAs()
    {
        return 'integration.gmail.init.failed';
    }

    public function broadcastWith()
    {
        return [
            'message' => $this->errorMessage,
        ];
    }
}
