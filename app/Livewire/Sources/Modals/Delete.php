<?php

namespace App\Livewire\Sources\Modals;

use App\Livewire\BaseComponent;
use App\Models\Source;
use App\Services\RssDeleteService;
use App\Traits\WithAuthorizationChecks;
use Livewire\Attributes\On;

class Delete extends BaseComponent
{
    use WithAuthorizationChecks;

    public ?int $sourceId = null;

    public string $sourceName = '';

    /**
     * Listen for the global confirmation event.
     */
    #[On('ui.source.confirm-delete')]
    public function confirmDelete(int $id, string $name)
    {
        $this->sourceId = $id;
        $this->sourceName = $name;

        // Show the modal via Flux
        $this->dispatch('modal-show', name: 'confirm-delete-rss-global');
    }

    /**
     * Perform the Safe Detach deletion via service.
     */
    public function delete(RssDeleteService $rssDeleteService)
    {
        if (! $this->sourceId) {
            return;
        }

        try {
            // Authorization + rate limit (using existing pattern from GlobalDisableHandler)
            $this->authorizeActionWithRateLimit(Source::class, $this->sourceId, 'delete-source-action', 'delete');
            $result = $rssDeleteService->delete(auth()->user(), $this->sourceId);

            if ($result) {
                // Notify UI to refresh
                $this->dispatch('business.list.status.changed',
                    action: 'items_removed',
                    ids: [$this->sourceId]
                );

                $this->dispatch('modal-close', name: 'confirm-delete-rss-global');

                $this->dispatchCompleted(
                    message: "RSS Source '{$this->sourceName}' removed.",
                    type: 'source.delete',
                    meta: ['source_id' => $this->sourceId]
                );
                $this->reset(['sourceId', 'sourceName']);
            } else {
                $this->dispatchFailed(
                    message: 'Could not remove the RSS source.',
                    type: 'source.delete',
                    meta: ['source_id' => $this->sourceId]
                );
            }

        } catch (\Throwable $e) {
            $this->handleException($e, 'RSS Deletion', ['source_id' => $this->sourceId], 'source.delete');
        }
    }

    public function render()
    {
        return view('livewire.sources.modals.delete');
    }
}
