<?php

namespace App\Livewire;

use App\Models\Source;
use App\Services\UpdateService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class GlobalMarkReadHandler extends BaseComponent
{
    use DispatchableNotifications, HasListActions, WithAuthorizationChecks;

    protected UpdateService $updateService;

    public function boot(UpdateService $updateService): void
    {
        $this->updateService = $updateService;
    }

    #[On('mark-source-as-read')]
    public function markAsRead($sourceId, ?string $clientToastId = null): void
    {
        // Livewire.dispatch keys map to parameter names: if clientToastId is not a separate
        // parameter it gets dropped and the server dispatches a duplicate toast.

        // Handle both direct integer and object { sourceId: X, clientToastId?: Y } payloads
        if (is_array($sourceId)) {
            $clientToastId = $sourceId['clientToastId'] ?? $clientToastId;
            $sourceId = $sourceId['sourceId'] ?? ($sourceId[0] ?? null);
        }

        if (! $sourceId) {
            return;
        }

        try {
            $userId = auth()->id();

            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'read-all-action', 'view');

            $count = $this->updateService->markSourceAsRead($userId, $sourceId);

            $this->dispatch('business.source.marked_read', sourceId: $sourceId);

            $this->dispatchListAction(
                'items_read',
                [$sourceId],
                ['action' => 'items_read', 'source_id' => $sourceId]
            );

            $suppressToast = (bool) $clientToastId;

            if ($count > 0) {
                $this->dispatchCompleted("$count updates marked as read", [], 'source.read.completed', suppressToast: $suppressToast);
            } else {
                $this->dispatchInfo('No unread updates found for this source', suppressToast: $suppressToast);
            }
        } catch (\Throwable $e) {
            $this->dismissClientToast($clientToastId);
            $this->dispatch('mark-read-failed', sourceId: $sourceId);
            $this->handleException($e, 'Mark source as read', ['source_id' => $sourceId], 'source.read');
        }
    }

    public function render()
    {
        return <<<'HTML'
            <div style="display: none;"></div>
        HTML;
    }
}
