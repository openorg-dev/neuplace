<?php

namespace App\Traits;

use App\Services\NotificationService;

trait DispatchableNotifications
{
    /**
     * Unify notification in database/logic AND frontend dispatch.
     */
    protected function notifyUser(string $type, string $message, string $displayMode = 'toast', array $meta = [], ?string $dedupKey = null, bool $suppressToast = false): void
    {
        $notification = app(NotificationService::class)->notify(
            userId: auth()->id(),
            type: $type,
            message: $message,
            meta: $meta,
            dedupKey: $dedupKey,
            displayMode: $displayMode
        );

        // 1. Livewire Local Refresh (Ensures zero-latency update for the current tab)
        $this->dispatch('notification-created');

        // Skip toast dispatch when the client already rendered it optimistically.
        if (! $suppressToast && $notification && $notification->display_mode === 'toast') {
            $arr = $notification->toArray();
            $arr['ui_config'] = $notification->ui_config;
            $arr['html'] = view('components.notifications.toast', ['toast' => $arr])->render();
            $this->dispatch('toast-created', notification: $arr);
        }
    }

    /**
     * Dismiss an optimistic client toast on failure.
     */
    protected function dismissClientToast(?string $clientToastId): void
    {
        if ($clientToastId) {
            $this->dispatch('ui.toast.dismiss-client', id: $clientToastId);
        }
    }

    protected function dispatchCompleted(string $message, array $events = [], ?string $type = null, ?string $dedupKey = null, array $meta = [], bool $suppressToast = false): void
    {
        $finalType = $type ?? 'system';
        if (! str_ends_with($finalType, '.completed')) {
            $finalType .= '.completed';
        }

        $this->notifyUser($finalType, $message, 'toast', $meta, $dedupKey, $suppressToast);

        foreach ($events as $event => $data) {
            if (is_array($data)) {
                $this->dispatch($event, ...$data);
            } else {
                $this->dispatch($event, $data);
            }
        }
    }

    protected function dispatchFailed(string $message, array $events = [], ?string $type = null, ?string $dedupKey = null, array $meta = []): void
    {
        $finalType = $type ?? 'system';
        if (! str_ends_with($finalType, '.failed')) {
            $finalType .= '.failed';
        }

        $this->notifyUser($finalType, $message, 'toast', $meta, $dedupKey);

        foreach ($events as $event => $data) {
            if (is_array($data)) {
                $this->dispatch($event, ...$data);
            } else {
                $this->dispatch($event, $data);
            }
        }
    }

    protected function dispatchInfo(string $message, array $events = [], ?string $type = null, ?string $dedupKey = null, array $meta = [], bool $suppressToast = false): void
    {
        $finalType = $type ?? 'system';
        if (! str_ends_with($finalType, '.info')) {
            $finalType .= '.info';
        }

        $this->notifyUser($finalType, $message, 'toast', $meta, $dedupKey, $suppressToast);

        foreach ($events as $event => $data) {
            if (is_array($data)) {
                $this->dispatch($event, ...$data);
            } else {
                $this->dispatch($event, $data);
            }
        }
    }

    protected function dispatchNotice(string $message, array $events = [], ?string $type = null, ?string $dedupKey = null, array $meta = []): void
    {
        $finalType = $type ?? 'system.notice';
        $this->notifyUser($finalType, $message, 'notice', $meta, $dedupKey);

        foreach ($events as $event => $data) {
            if (is_array($data)) {
                $this->dispatch($event, ...$data);
            } else {
                $this->dispatch($event, $data);
            }
        }
    }

    protected function dispatchAlert(string $message, array $events = [], ?string $type = null, ?string $dedupKey = null, array $meta = []): void
    {
        $finalType = $type ?? 'system.alert';
        $this->notifyUser($finalType, $message, 'alert', $meta, $dedupKey);

        foreach ($events as $event => $data) {
            if (is_array($data)) {
                $this->dispatch($event, ...$data);
            } else {
                $this->dispatch($event, $data);
            }
        }
    }
}
