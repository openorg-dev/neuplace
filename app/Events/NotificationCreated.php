<?php

namespace App\Events;

use App\Models\UserNotification;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $notification;

    public int $userId;

    /**
     * Create a new event instance.
     */
    public function __construct(UserNotification $notification)
    {
        $this->notification = $notification->toArray();
        // Append ui_config and resolved_action_url for immediate UI use
        $this->notification['ui_config'] = $notification->ui_config;
        if ($notification->action_url) {
            $this->notification['resolved_action_url'] = $notification->resolved_action_url;
        }

        // Pre-render Blade HTML for instant Alpine.js display (Zero-Latency Toasts)
        if ($notification->display_mode === 'toast') {
            $this->notification['html'] = view('components.notifications.toast', ['toast' => $this->notification])->render();
        }

        $this->userId = $notification->user_id;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.'.$this->userId),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'NotificationCreated';
    }
}
