<?php

declare(strict_types=1);

namespace App\Livewire\Topics;

use App\Livewire\Sources\Index;
use App\Services\Tagging\TaggingVocabulary;

/**
 * Active sources followed by the user that carry this tag.
 * Disabled sources are excluded to stay consistent with the topic page counts.
 */
class TopicSources extends Index
{
    public string $topic = '';

    public function mount(string $topic = ''): void
    {
        abort_unless(app(TaggingVocabulary::class)->isBrowsableTag($topic), 404);

        $this->topic = $topic;

        parent::mount();
    }

    protected function getPaginator(int $page, int $perPage, array $excludeIds = [])
    {
        return $this->sourceService->getUserSourcesWithPagination(
            auth()->id(),
            $page,
            $perPage,
            'active',
            $excludeIds,
            $this->topic,
        );
    }

    public function render()
    {
        return view('livewire.topics.topic-sources', [
            'infiniteScrollEnabled' => $this->lastPage > 1,
            'topicLabel' => app(TaggingVocabulary::class)->tagLabel($this->topic),
        ])->layout($this->resolveLayout());
    }
}
