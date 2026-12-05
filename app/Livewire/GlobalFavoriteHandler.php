<?php

namespace App\Livewire;

use App\Constants\ListAction;
use App\Models\Source;
use App\Services\FavoriteService;
use App\Services\UserSourceSettingService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class GlobalFavoriteHandler extends BaseComponent
{
    use DispatchableNotifications, HasListActions, WithAuthorizationChecks;

    // protected FavoriteService $favoriteService;
    protected UserSourceSettingService $service;

    public function boot(): void
    {
        $this->service = app(UserSourceSettingService::class);
    }

    #[On('toggle-favorite')]
    public function toggleFavorite($sourceId = null): void
    {
        // Handle both direct integer and object { sourceId: X } payloads
        if (is_array($sourceId)) {
            $sourceId = $sourceId['sourceId'] ?? ($sourceId[0] ?? null);
        }

        if (! $sourceId) {
            return;
        }

        $user = auth()->user();

        try {
            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'favorite-action', 'view');

            $result = $this->service->toggleFavorite($user->id, $sourceId);

            if ($result['success']) {

                $this->dispatch('favorite-toggled', sourceId: $sourceId, isFavorite: $result['is_favorite']);

                $this->dispatchListAction(
                    ListAction::ITEMS_FAVORITE_TOGGLED,
                    [$sourceId],
                    ['isFavorite' => $result['is_favorite']]
                );

            } else {
                $this->dispatchFailed($result['message'], [], 'source.favorite.failed');
                $this->dispatch('favorite-toggle-failed', sourceId: $sourceId);
            }
        } catch (\Throwable $e) {
            $this->handleException($e, 'Favorite toggle', ['source_id' => $sourceId], 'source.favorite');
            $this->dispatch('favorite-toggle-failed', sourceId: $sourceId);
        }
    }
}
