<?php

namespace App\Livewire;

use App\Constants\ListAction;
use App\Models\Source;
use App\Services\UserSourceSettingService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class GlobalWatchlistHandler extends BaseComponent
{
    use DispatchableNotifications, HasListActions, WithAuthorizationChecks;

    protected UserSourceSettingService $service;

    public function boot(): void
    {
        $this->service = app(UserSourceSettingService::class);
    }

    #[On('toggle-watchlist')]
    public function toggleWatchlist($sourceId = null): void
    {
        if (is_array($sourceId)) {
            $sourceId = $sourceId['sourceId'] ?? ($sourceId[0] ?? null);
        }

        if (! $sourceId) {
            return;
        }

        $user = auth()->user();

        try {
            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'watchlist-action', 'view');

            $result = $this->service->toggleWatchlist($user->id, $sourceId);

            if ($result['success']) {
                $this->dispatch('watchlist-toggled', sourceId: $sourceId, isWatchlistActive: $result['is_watchlist_active']);

                $this->dispatchListAction(
                    ListAction::ITEMS_WATCHLIST_TOGGLED,
                    [$sourceId],
                    ['isWatchlistActive' => $result['is_watchlist_active']]
                );

            } else {
                $this->dispatchFailed($result['message'], [], 'source.watchlist.failed');
                $this->dispatch('watchlist-toggle-failed', sourceId: $sourceId);
            }
        } catch (\Throwable $e) {
            $this->handleException($e, 'Watchlist toggle', ['source_id' => $sourceId], 'source.watchlist');
            $this->dispatch('watchlist-toggle-failed', sourceId: $sourceId);
        }
    }

    public function render()
    {
        return <<<'HTML'
      <div></div>
      HTML;
    }
}
