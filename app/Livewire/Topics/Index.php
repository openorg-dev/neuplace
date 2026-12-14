<?php

declare(strict_types=1);

namespace App\Livewire\Topics;

use App\Services\Tagging\TaggingVocabulary;
use App\Services\UpdateService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Every topic and kind found among the sources the user follows.
 */
class Index extends Component
{
    #[On('business.list.status.changed')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshTopics(): void
    {
        // Rendering again reads the current tags and counts.
    }

    public function render()
    {
        $layout = request()->route()?->defaults['layout'] ?? 'viewer';

        $tags = app(UpdateService::class)->allTagsForUser(Auth::user());

        return view('livewire.topics.index', [
            'tags' => $tags,
            // Uncategorized is listed but is not a topic.
            'topicCount' => count(array_filter($tags, fn (array $tag) => $tag['key'] !== TaggingVocabulary::UNCATEGORIZED)),
        ])->layout("components.layouts.{$layout}");
    }
}
