<?php

namespace App\Livewire\Sources;

use App\Livewire\BaseSources;
use App\Models\Source;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

class DiscoveriesList extends BaseSources
{
    public string $sourceType = 'discoveries';

    /**
     * Load sources discovered in the last 24 hours.
     */
    protected function loadSources(bool $useCache = true): Collection
    {
        $userId = auth()->id();

        // 🎯 For "Discoveries", we fetch sources created in the last 24 hours
        // that have at least one email for this user.
        return Source::query()
            ->where('created_at', '>=', now()->subDay())
            ->whereHas('updates', function ($q) use ($userId) {
                $q->where('user_id', $userId);
            })
            ->withEngagementCounts($userId)
            ->with([
                'userSettings' => fn ($q) => $q->where('user_id', $userId),
            ])
            ->orderBy('created_at', 'desc')
            ->get();
    }

    #[On('source-favorited')]
    public function handleSourceFavorited($sourceId)
    {
        $this->loadInitialSources(false);
    }

    /**
     * Resolve appropriate layout based on route context
     */
    protected function resolveLayout(): string
    {
        return (request()->route()?->defaults['layout'] ?? 'app') === 'viewer'
            ? 'components.layouts.viewer'
            : 'components.layouts.app';
    }

    public function render()
    {
        return view('livewire.sources.discoveries-list')
            ->layout($this->resolveLayout());
    }
}
