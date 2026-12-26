<?php

namespace App\Traits\Sources;

use App\Recon\DTO\ReconContext;
use App\Recon\ReconEngine;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * "More in <topic>" section on the source page.
 * Shared by ViewerList and Show, which both render livewire.sources.viewer-list
 * and read this computed property; each component provides $sourceId.
 */
trait HasRelatedSources
{
    /**
     * Latest updates from other sources in the same topic as this source.
     * Also returns a reason when empty so the UI can distinguish disabled,
     * still processing, and multi-topic states.
     *
     * @return array{reason: string, topic_label: ?string, updates: array<int, array<string, mixed>>}
     */
    #[Computed]
    public function relatedSources(): array
    {
        $user = Auth::user();

        if (! $this->sourceId || ! $user) {
            return ['reason' => 'no_focus_source', 'topic_label' => null, 'updates' => []];
        }

        $result = app(ReconEngine::class)->runModule(
            'related-sources',
            $user,
            new ReconContext(user: $user, focusSourceId: $this->sourceId),
        );

        // runModule returns null when the module is disabled in config; the section is omitted.
        if (! $result) {
            return ['reason' => 'module_disabled', 'topic_label' => null, 'updates' => []];
        }

        return [
            'reason' => $result->meta['reason'] ?? 'error',
            'topic_label' => $result->meta['topic_label'] ?? null,
            'updates' => $result->signals,
        ];
    }
}
