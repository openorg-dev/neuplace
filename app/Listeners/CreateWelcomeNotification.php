<?php

namespace App\Listeners;

use App\Services\NotificationService;
use Illuminate\Auth\Events\Registered;

class CreateWelcomeNotification
{
    /**
     * Create the event listener.
     */
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Handle the event.
     */
    public function handle(Registered $event): void
    {
        $this->notificationService->notify(
            userId: $event->user->id,
            type: 'auth.welcome',
            message: 'Welcome to Neuplace... Connect your Gmail to get started',
            meta: [],
            dedupKey: 'welcome_notification',
            actionText: 'Connect',
            actionUrl: 'google.connect', // Route name for the connect action
            isDismissible: true,
            displayMode: 'alert'
        );
    }
}
