<?php

namespace App\Livewire;

use App\Constants\ListAction;
use App\Models\Source;
use App\Services\UserSourceSettingService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class GlobalPinHandler extends BaseComponent
{
    use DispatchableNotifications, HasListActions, WithAuthorizationChecks;

    protected UserSourceSettingService $settingService;

    public function boot(): void
    {
        $this->settingService = app(UserSourceSettingService::class);
    }

    #[On('toggle-pin')]
    public function togglePin($sourceId): void
    {
        $clientToastId = null;

        if (is_array($sourceId)) {
            $clientToastId = $sourceId['clientToastId'] ?? null;
            $sourceId = $sourceId['sourceId'] ?? ($sourceId[0] ?? null);
        }

        if (! $sourceId) {
            return;
        }

        try {
            $user = auth()->user();

            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'pin-action', 'view');

            $result = $this->settingService->togglePin($user->id, $sourceId);

            if ($result['success']) {
                $this->dispatchCompleted($result['message'], [
                    'pin-toggled' => ['sourceId' => $sourceId, 'isPinned' => $result['is_pinned']],
                ], 'source.pin.completed', suppressToast: true);

                $this->dispatchListAction(
                    ListAction::ITEMS_PIN_TOGGLED,
                    [$sourceId],
                    ['isPinned' => $result['is_pinned']]
                );
            } else {
                $this->dismissClientToast($clientToastId);
                $this->dispatchFailed($result['message'], [], 'source.pin.failed');
                $this->dispatch('pin-toggle-failed', sourceId: $sourceId);
            }
        } catch (\Throwable $e) {
            $this->dismissClientToast($clientToastId);
            $this->handleException($e, 'Pin toggle', ['source_id' => $sourceId], 'source.pin');
            $this->dispatch('pin-toggle-failed', sourceId: $sourceId);
        }
    }

    public function render()
    {
        return view('livewire.global-pin-handler');
    }
}
