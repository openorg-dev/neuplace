<?php

declare(strict_types=1);

namespace App\Livewire\Sources;

use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\Source;
use App\Services\SourceService;
use App\Services\Tagging\TaggingVocabulary;
use App\Services\UpdateService;
use App\Services\Viewer\SourcePayloadBuilder;
use App\Support\EmailRenderUrl;
use App\Support\OriginalUrl;
use App\Traits\HandlesComponentExceptions;
use App\Traits\HandlesUpdateNavigation;
use App\Traits\Updates\HasUpdateActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ReaderTopic extends Component
{
    use HandlesComponentExceptions, HandlesUpdateNavigation, HasUpdateActions;

    #[Locked]
    public int $sourceId;

    #[Locked]
    public int|string|null $currentUpdateId = null;

    /** @var array{key: string, label: string, url: string, empty: bool}|null */
    public ?array $tag = null;

    public array $updates = [];

    public ?array $update_item = null;

    public bool $isProcessing = false;

    public bool $authorized = false;

    protected UpdateService $updateService;

    protected SourceService $sourceService;

    protected TaggingVocabulary $vocabulary;

    public function boot(UpdateService $updateService, SourceService $sourceService, TaggingVocabulary $vocabulary): void
    {
        $this->updateService = $updateService;
        $this->sourceService = $sourceService;
        $this->vocabulary = $vocabulary;
    }

    public function mount(int $sourceId, int|string|null $currentUpdateId = null): void
    {
        $this->sourceId = $sourceId;
        $this->currentUpdateId = $currentUpdateId;

        try {
            $user = Auth::user();
            $source = Source::find($sourceId);

            if (! $source || ! $user || $user->cannot('view', $source)) {
                $this->authorized = false;

                return;
            }

            $tag = $this->vocabulary->displayTagFor(
                $source->topic,
                $source->purpose,
                $source->status_tagging,
                $user,
                showEmptyState: false,
            );

            if (! $tag) {
                $this->authorized = false;

                return;
            }

            $this->authorized = true;
            $this->tag = $tag;

            $paginator = $this->updateService->getTopicUpdates($user->id, $tag['key'], 1, ReaderLatest::LIMIT, false, $sourceId);

            $tz = $user->timezone ?? 'UTC';
            $stripEmojis = $user->preferences['appearance']['strip_emojis'] ?? false;

            $this->updates = collect($paginator->items())
                ->map(fn ($item) => UpdateDTO::fromModel($item, null, $tz, $stripEmojis)->toLeanArray())
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $this->handleException($e, 'Reader topic mount', ['source_id' => $sourceId]);
            $this->authorized = false;
            $this->tag = null;
            $this->updates = [];
        }
    }

    /**
     * Rebuilds the section without a page reload when the tagging preference changes.
     */
    #[On('tagging-preference-changed')]
    public function refreshTagging(): void
    {
        $this->authorized = false;
        $this->tag = null;
        $this->updates = [];
        $this->mount($this->sourceId, $this->currentUpdateId);
    }

    public function selectListItem(int|string $id, ?string $section = null, bool $fromClient = false): void
    {
        if (! $this->authorized || (! $fromClient && $this->isProcessing)) {
            return;
        }

        if ($fromClient) {
            $this->skipRender();
        }

        $this->isProcessing = true;

        try {
            $selected = $this->handleUpdateSelection($id);

            if (! $selected) {
                if ($fromClient) {
                    $this->dispatch('ui.stack.selection-failed', id: (int) $id);
                }

                return;
            }

            $rowSourceId = (int) ($selected['source_id'] ?? $selected['source']['id'] ?? 0);

            if ($rowSourceId <= 0) {
                return;
            }

            $payload = SourcePayloadBuilder::build($rowSourceId, [
                'type' => 'iframe',
                'title' => $selected['subject'],
                'id' => $selected['id'],
                'publicId' => $selected['public_id'],
                'formatted_date' => $selected['formatted_date'] ?? null,
                'sourceType' => $selected['source_type'] ?? 'email',
                'context' => 'topics',
                'url' => EmailRenderUrl::generate($selected['public_id'], Auth::id()),
                'originalUrl' => OriginalUrl::forPublicId($selected['public_id']),
                'isSaved' => $selected['is_saved'] ?? ($selected['saved_at'] !== null),
                'isNavigation' => false,
                'direction' => null,
            ]);

            if ($fromClient) {
                $this->dispatch('ui.stack.sync-metadata', $payload);
            } else {
                $this->dispatch('ui.stack.push', $payload);
            }
        } finally {
            $this->isProcessing = false;
        }
    }

    public function render()
    {
        return view('livewire.sources.reader-topic');
    }
}
