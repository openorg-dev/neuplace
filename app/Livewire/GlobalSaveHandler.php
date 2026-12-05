<?php

namespace App\Livewire;

use App\Constants\UpdateAction;
use App\Models\ExtractedEmail;
use App\Services\UpdateService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\Updates\HasUpdateActions;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class GlobalSaveHandler extends BaseComponent
{
    use DispatchableNotifications, HasListActions, HasUpdateActions, WithAuthorizationChecks;

    protected UpdateService $updateService;

    public function boot(): void
    {
        $this->updateService = app(UpdateService::class);
    }

    #[On('toggle-save')]
    public function toggleSave(int $updateId): void
    {
        $user = auth()->user();

        try {
            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(
                ExtractedEmail::class,
                $updateId,
                'save-toggle',
                'view'
            );

            $result = $this->updateService->toggleSaved($user->id, $updateId);

            if (! $result['success']) {
                $this->dispatchFailed('Save operation failed!', [], 'update.save.failed');
                $this->dispatch('save-toggle-failed', updateId: $updateId);

                return;
            }

            $this->dispatchUpdateAction(
                UpdateAction::ITEMS_SAVE_TOGGLED,
                [$updateId],
                ['isSaved' => $result['isSaved']]
            );

            // 🧠 Spotlight Cache Sync: Ensure the saved state is persisted in the Spotlight section
            $update = ExtractedEmail::find($updateId);
            if ($update) {
                app(\App\Domain\Updates\SpotlightEngine::class)->updateItemInCache($user->id, $updateId, [
                    'saved_at' => $update->saved_at ? $update->saved_at->toIso8601String() : null,
                ]);
            }

        } catch (\Throwable $e) {
            $this->handleException($e, 'Save toggle', ['email_id' => $updateId], 'update.save');
            $this->dispatch('save-toggle-failed', updateId: $updateId);
        }
    }
}
