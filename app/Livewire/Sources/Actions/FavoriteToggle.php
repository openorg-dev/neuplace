<?php

namespace App\Livewire\Sources\Actions;

use App\Livewire\BaseComponent;
use App\Models\Source;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class FavoriteToggle extends BaseComponent
{
    use WithAuthorizationChecks;

    public int $sourceId;

    public bool $isFavorite = false;

    public string $size = 'base';

    public string $variant = 'filled';

    public bool $isLoading = false;

    public function mount(int $sourceId)
    {
        $this->sourceId = $sourceId;

        try {
            $user = auth()->user();

            // Authorization + rate limit
            $this->authorizeActionWithRateLimit(Source::class, $sourceId, 'favorite-check', 'view');

            $source = Source::with(['userSettings' => function ($q) use ($user) {
                $q->where('user_id', $user->id);
            }])->findOrFail($sourceId);
            $sourceSettings = $source->userSettings->first();

            // is favorite
            $this->isFavorite = $sourceSettings?->is_favorite ?? false;

        } catch (\Throwable $e) {
            $this->handleException($e, 'Favorite mount', ['source_id' => $sourceId]);
            $this->isFavorite = false;
        }
    }

    // toggle function to disptach global event
    public function toggleFavorite()
    {
        // be optimistic
        $this->isFavorite = ! $this->isFavorite;
        $this->dispatch('toggle-favorite', $this->sourceId);
    }

    #[On('favorite-toggled')]
    public function updateFavoriteStatus(int $sourceId, bool $isFavorite)
    {
        if ($sourceId === $this->sourceId) {
            $this->isFavorite = $isFavorite;
            $this->isLoading = false;
        }
    }

    #[On('favorite-toggle-failed')]
    public function handleToggleFailed(int $sourceId): void
    {
        if ($sourceId === $this->sourceId) {
            $this->isFavorite = ! $this->isFavorite;
            $this->isLoading = false;
        }
    }

    public function render()
    {
        return view('livewire.sources.actions.favorite-toggle');
    }
}
