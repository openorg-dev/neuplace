<?php

declare(strict_types=1);

namespace App\Livewire\Topics;

use App\Livewire\BaseSources;
use App\Services\SourceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

class Custom extends BaseSources
{
    public string $sourceType = 'topics';

    public string $keyPrefix = '';

    /** @var array<int, string> */
    public array $topics = [];

    public function boot(SourceService $sourceService): void
    {
        $this->sourceService = $sourceService;

        if (! isset($this->sources)) {
            $this->sources = collect();
        }
    }

    public function mount(): void
    {
        $this->loadInitialSources();
    }

    protected function loadSources(bool $useCache = true): Collection
    {
        $user = Auth::user();
        if (! $user || ! $user->usesAutoTagging() || $this->topics === []) {
            return collect();
        }

        return $this->sourceService->getTopicsSources($user->id, $this->topics, 8);
    }

    #[On('rename-source')]
    public function handleRenameSource(int $sourceId, string $newName, ?string $context = null): void
    {
        if ($context !== $this->sourceType) {
            return;
        }

        $this->renameSource(
            $sourceId,
            $newName,
            fn (bool $useCache) => $this->loadInitialSources($useCache),
        );
    }

    #[On('ui.business.email.received')]
    #[On('business.list.status.changed')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshList(): void
    {
        $this->loadInitialSources(false);
    }

    public function render()
    {
        return view('livewire.topics.custom', [
            'sources' => $this->sources->values()->toArray(),
        ]);
    }
}
