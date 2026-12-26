<?php

namespace App\Livewire\Sources;

use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\Source;
use App\Services\SourceService;
use App\Services\UpdateService;
use App\Services\Viewer\SourcePayloadBuilder;
use App\Support\EmailRenderUrl;
use App\Support\OriginalUrl;
use App\Traits\HandlesComponentExceptions;
use App\Traits\HandlesUpdateNavigation;
use App\Traits\Updates\HasUpdateActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReaderLatest extends Component
{
    use HandlesComponentExceptions, HandlesUpdateNavigation, HasUpdateActions;

    #[Locked]
    public int $sourceId;

    #[Locked]
    public int|string|null $currentUpdateId = null;

    public ?string $sourceName = null;

    public ?string $sourceSlug = null;

    public array $updates = [];

    public ?array $update_item = null;

    public bool $isProcessing = false;

    public bool $authorized = false;

    public const LIMIT = 5;

    public bool $hasMore = false;

    protected UpdateService $updateService;

    protected SourceService $sourceService;

    public function boot(UpdateService $updateService, SourceService $sourceService): void
    {
        $this->updateService = $updateService;
        $this->sourceService = $sourceService;
    }

    public function mount(int $sourceId, int|string|null $currentUpdateId = null): void
    {
        $this->sourceId = $sourceId;
        $this->currentUpdateId = $currentUpdateId;

        $user = Auth::user();
        $source = Source::find($sourceId);

        if (! $source || ! $user || $user->cannot('view', $source)) {
            $this->authorized = false;

            return;
        }

        $this->authorized = true;
        $this->sourceName = $source->source_name;
        $this->sourceSlug = $source->slug;

        $paginator = $this->updateService->getSourceUpdates($user->id, $sourceId, 1, self::LIMIT, false);
        $this->hasMore = $paginator->total() > self::LIMIT;

        $tz = $user->timezone ?? 'UTC';
        $stripEmojis = $user->preferences['appearance']['strip_emojis'] ?? false;

        $this->updates = collect($paginator->items())
            ->map(fn ($item) => UpdateDTO::fromModel($item, null, $tz, $stripEmojis)->toLeanArray())
            ->values()
            ->all();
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

            $payload = SourcePayloadBuilder::build($this->sourceId, [
                'type' => 'iframe',
                'title' => $selected['subject'],
                'id' => $selected['id'],
                'publicId' => $selected['public_id'],
                'formatted_date' => $selected['formatted_date'] ?? null,
                'sourceType' => $selected['source_type'] ?? 'email',
                'context' => 'sources',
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
        $hasOtherUpdates = $this->authorized && collect($this->updates)->contains(function (array $update): bool {
            if ($this->currentUpdateId === null) {
                return true;
            }

            return (string) ($update['id'] ?? '') !== (string) $this->currentUpdateId
                && (string) ($update['public_id'] ?? '') !== (string) $this->currentUpdateId;
        });

        return view('livewire.sources.reader-latest', [
            'hasOtherUpdates' => $hasOtherUpdates,
        ]);
    }
}
