<?php

namespace App\Livewire;

use App\Constants\ListAction;
use App\Models\Source;
use App\Services\UserSourceSettingService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class GlobalDisableHandler extends BaseComponent
{
    use DispatchableNotifications, HasListActions, WithAuthorizationChecks;

    protected UserSourceSettingService $settingService;

    public $showFirstTimeModal = false;

    public $pendingSourceId = null;

    public function boot(): void
    {
        $this->settingService = app(UserSourceSettingService::class);
    }

    #[On('toggle-disable')]
    public function toggleDisable($sourceId): void
    {
        // Handle both direct integer and object { sourceId: X } payloads
        if (is_array($sourceId)) {
            $sourceId = $sourceId['sourceId'] ?? ($sourceId[0] ?? null);
        }

        if (! $sourceId) {
            return;
        }

        $user = auth()->user();

        // First-time disable modal logic
        $setting = $this->settingService->findForUser($user->id, $sourceId);
        $isDisabled = $setting ? $setting->is_disabled : false;

        if (! $isDisabled && ! ($user->preferences['has_seen_disable_modal'] ?? false)) {
            $this->pendingSourceId = $sourceId;
            $this->showFirstTimeModal = true;

            return;
        }

        $this->performToggle($sourceId);
    }

    public function confirmDisable()
    {
        $user = auth()->user();
        $prefs = $user->preferences ?? [];
        $prefs['has_seen_disable_modal'] = true;
        $user->update(['preferences' => $prefs]);

        $this->showFirstTimeModal = false;

        if ($this->pendingSourceId) {
            $this->performToggle($this->pendingSourceId);
            $this->pendingSourceId = null;
        }
    }

    public function cancelDisable()
    {
        if ($this->pendingSourceId) {
            $this->dispatch('disable-toggle-failed', sourceId: $this->pendingSourceId);
        }
        $this->showFirstTimeModal = false;
        $this->pendingSourceId = null;
    }

    private function performToggle($sourceId)
    {
        try {
            $user = auth()->user();

            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'disable-action', 'view');

            $result = $this->settingService->toggleDisable($user->id, $sourceId);

            if ($result['success']) {
                $this->dispatch('disable-toggled', sourceId: $sourceId, isDisabled: $result['is_disabled']);

                $this->dispatchListAction(
                    ListAction::ITEMS_DISABLE_TOGGLED, // We can keep this action name for now or update it later
                    [$sourceId],
                    ['isSourceDisabled' => $result['is_disabled']]
                );
            } else {
                $this->dispatchFailed($result['message'], [], 'source.disable.failed');
                $this->dispatch('disable-toggle-failed', sourceId: $sourceId);
            }
        } catch (\Throwable $e) {
            $this->handleException($e, 'Disable toggle', ['source_id' => $sourceId], 'source.disable');
            $this->dispatch('disable-toggle-failed', sourceId: $sourceId);
        }
    }

    public function render()
    {
        return view('livewire.global-disable-handler');
    }
}
