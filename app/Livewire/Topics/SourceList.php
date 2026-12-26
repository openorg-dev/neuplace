<?php

declare(strict_types=1);

namespace App\Livewire\Topics;

use App\Livewire\BaseSources;
use App\Services\SourceService;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;

/**
 * Sources of one topic. Mounted once by the viewer with no topic; the topic arrives
 * from the browser through setTopic() whenever a topic page is the active layer.
 */
class SourceList extends BaseSources
{
    public string $sourceType = 'topic';

    public string $keyPrefix = '';

    public string $topic = '';

    public function boot(SourceService $sourceService): void
    {
        $this->sourceService = $sourceService;

        if (! isset($this->sources)) {
            $this->sources = collect();
        }
    }

    public function mount(): void
    {
        // Nothing to load until a topic page asks for its sources.
    }

    public function setTopic(string $topic): void
    {
        $this->topic = $topic;
        $this->reloadSources(false);
    }

    protected function loadSources(bool $useCache = true): Collection
    {
        $user = Auth::user();
        if (
            ! $user
            || $this->topic === ''
            || ! $user->usesAutoTagging()
            || ! app(TaggingVocabulary::class)->isBrowsableTag($this->topic)
        ) {
            return collect();
        }

        return $this->sourceService->getTopicSources($user->id, $this->topic);
    }

    /**
     * A failing query leaves the aside empty instead of breaking the page.
     */
    private function reloadSources(bool $useCache = true): void
    {
        try {
            $this->loadInitialSources($useCache);
        } catch (\Throwable $e) {
            Log::warning('Topic aside could not load sources: '.$e->getMessage());
            $this->sources = collect();
            $this->counts = [];
        }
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
            fn (bool $useCache) => $this->reloadSources($useCache),
        );
    }

    #[On('ui.business.email.received')]
    #[On('business.list.status.changed')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshList(): void
    {
        if ($this->topic === '') {
            return;
        }

        $this->reloadSources(false);
    }

    public function render()
    {
        return view('livewire.topics.source-list', [
            'sources' => $this->sources->values()->toArray(),
        ]);
    }
}
