<?php

namespace App\Livewire\Sources;

use App\Domain\Sources\DTO\SourceDTO;
use App\Domain\Updates\BurstGrouper;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Livewire\BaseUpdates;
use App\Models\Source;
use App\Services\Tagging\TaggingVocabulary;
use App\Services\UserSourceSettingService;
use App\Support\EmailRenderUrl;
use App\Support\OriginalUrl;
use App\Traits\Sources\HasRelatedSources;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

class ViewerList extends BaseUpdates
{
    use HasRelatedSources;

    public $source;

    public $update;

    public ?string $initialDeepLinkId = null; // 👈 Standardized for hydration sync

    public ?string $layerKey = null;

    public function mount(?int $sourceId = null, ?string $initialDeepLinkId = null): void
    {
        $this->layerKey = request('layerKey');
        $this->sourceId = $sourceId;
        $this->initialDeepLinkId = $initialDeepLinkId;

        $this->config['collectionItemType'] = 'sources';
        $this->timestampField = 'sent_at';

        if (! $this->source && $sourceId) {
            $this->source = Source::forUser(auth()->id())
                ->withEngagementCounts(auth()->id())
                ->orderByLastEmailSent(auth()->id())
                ->find($sourceId);
        }

        $this->enableTodaySection('Today', 24);

        // Reset the sidebar unread dot for this visit.
        if ($this->sourceId && auth()->id()) {
            app(UserSourceSettingService::class)->markViewed(auth()->id(), $this->sourceId);
        }

        parent::mount();

        // 🚀 HARD RESET: Ensure navigation state is fresh for this source
        $this->navigationIds = [];
        $this->currentIndex = -1;

        // 🌿 Transform source for Masthead (Handle both Model and pre-transformed Array)
        if ($this->source) {
            if ($this->source instanceof Source) {
                $metrics = $this->resolveMetricsForSource($this->sourceId);
                $this->source = SourceDTO::fromModel($this->source, $metrics)->toArray();
            } elseif (is_array($this->source) && empty($this->source['metrics'])) {
                $this->source['metrics'] = $this->resolveMetricsForSource($this->sourceId);
            }

            // Dispatch counts to initialize Alpine SourceStateStore on hard reload
            $this->dispatch('ui.init.source.counts', counts: [
                $this->source['id'] => [
                    'unread' => $this->source['metrics']['unread_count'] ?? $this->source['unread_count'] ?? 0,
                    'read' => $this->source['metrics']['read_count'] ?? $this->source['read_count'] ?? 0,
                    'total' => $this->source['metrics']['total_count'] ?? $this->source['total_count'] ?? 0,
                    'engagement' => $this->source['metrics']['engagement_rate'] ?? $this->source['engaged_count'] ?? 0,
                ],
            ]);
        }

        if ($this->initialDeepLinkId) {
            $allIds = array_column($this->updates, 'id');
            $allPublicIds = array_column($this->updates, 'public_id');

            $index = array_search($this->initialDeepLinkId, $allPublicIds);
            if ($index === false) {
                $index = array_search($this->initialDeepLinkId, $allIds);
            }

            if ($index !== false) {
                $this->currentIndex = (int) $index;
            }

            // syncDeepLinkMetadata dispatching is already handled by parent::mount() flow
        }
    }

    protected function loadUpdates(int $page = 1, int $perPage = 20): Collection
    {
        $paginator = $this->updateService->getSourceUpdates(
            auth()->id(),
            $this->sourceId,
            $page,
            $perPage,
            $this->showUnreadOnly
        );

        $this->lastPage = $paginator->lastPage();
        $this->totalCount = $paginator->total();

        // 🚀 NORMALIZE: Convert models to DTO arrays for consistency with BaseUpdates logic
        $userForDto = Auth::user();
        $tz = $userForDto?->timezone ?? 'UTC';
        $stripEmojis = $userForDto?->preferences['appearance']['strip_emojis'] ?? false;

        return collect($paginator->items())->map(function ($item) use ($tz, $stripEmojis) {
            return UpdateDTO::fromModel($item, null, $tz, $stripEmojis)->toLeanArray();
        });
    }

    public function selectListItem(int|string $id, ?string $section = null, bool $fromClient = false): void
    {
        // Do not drop read state if the client already opened the layer.
        if (! $fromClient && $this->isProcessing) {
            return;
        }

        $this->initialDeepLinkId = $id;

        parent::selectListItem($id, $section, $fromClient);
    }

    #[Computed]
    public function groupedUpdates(): array
    {
        return app(BurstGrouper::class)
            ->process(collect($this->updates), 'sent_at')
            ->toArray();
    }

    public function render()
    {
        // Fail-safe: Ensure source is transformed with metrics before hitting the view
        if ($this->source) {
            if ($this->source instanceof Source) {
                $metrics = $this->resolveMetricsForSource($this->sourceId);
                $this->source = SourceDTO::fromModel($this->source, $metrics)->toArray();
            } elseif (is_array($this->source) && (! isset($this->source['metrics']) || empty($this->source['metrics']))) {
                $this->source['metrics'] = $this->resolveMetricsForSource($this->sourceId);
            }
        }

        return $this->renderWithInfiniteScroll('livewire.sources.viewer-list', [
            'groupedUpdates' => $this->groupedUpdates,
            'collectionItemType' => $this->config['collectionItemType'] ?? 'sources',
            'viewMode' => $this->viewMode ?? 'list',
        ]);
    }

    protected function onItemSelected($item, bool $fromClient = false)
    {
        // Skip fresh DB lookup - $item is already authorized and synchronized
        $this->dispatchGlobalViewer($item, false, null, $fromClient);
    }

    protected function onItemNavigated($item, $direction)
    {
        // Skip fresh DB lookup - $item is already authorized and synchronized
        $this->dispatchGlobalViewer($item, true, $direction);
    }

    protected ?array $cachedSourceMetadata = null;

    private function dispatchGlobalViewer($item, bool $isNavigation, ?string $direction = null, bool $fromClient = false)
    {

        $itemObj = is_array($item) ? (object) $item : $item;

        if (! $this->cachedSourceMetadata) {
            if (! $this->source || ! is_array($this->source)) {
                // Fallback if source data is missing (should not happen in ViewerList)
                $this->cachedSourceMetadata = [
                    'name' => 'Source',
                    'domain' => '',
                    'avatar_url' => null,
                    'is_favorite' => false,
                    'is_disabled' => false,
                    'slug' => null,
                    'metrics' => [],
                ];
            } else {
                $this->cachedSourceMetadata = [
                    'name' => $this->source['name'] ?? 'Source',
                    'domain' => $this->source['domain'] ?? '',
                    'avatar_url' => $this->source['avatar_url'] ?? null,
                    'is_favorite' => $this->source['is_favorite'] ?? false,
                    'is_disabled' => $this->source['is_disabled'] ?? false,
                    'is_watched' => $this->source['watchlist_type'] !== null && isset($this->source['watchlist_type']),
                    'slug' => $this->source['slug'] ?? null,
                    'metrics' => $this->source['metrics'] ?? [],
                ];
            }
        }
        $itemObj = is_array($item) ? (object) $item : $item;

        $payload = [
            'type' => 'iframe',
            'id' => $itemObj->id,
            'publicId' => $itemObj->public_id,
            'formatted_date' => $itemObj->formatted_date ?? null,
            'context' => 'sources',
            'url' => EmailRenderUrl::generate($itemObj->public_id, auth()->id()),
            'originalUrl' => OriginalUrl::forPublicId($itemObj->public_id),
            'title' => $itemObj->subject,
            'source' => [
                'id' => $this->sourceId,
                'name' => $this->cachedSourceMetadata['name'],
                'domain' => $this->cachedSourceMetadata['domain'],
                'slug' => $this->cachedSourceMetadata['slug'],
                'avatar_url' => $this->cachedSourceMetadata['avatar_url'],
                'primary_domain' => $this->source['primary_domain'] ?? null,
                'source_type' => $this->source['source_type'] ?? null,
                'origin' => $this->source['origin'] ?? null,
                'tag' => app(TaggingVocabulary::class)->displayTagFor(
                    $this->source['topic'] ?? null,
                    $this->source['purpose'] ?? null,
                    $this->source['status_tagging'] ?? null,
                    auth()->user(),
                ),
                'metrics' => $this->cachedSourceMetadata['metrics'],
            ],
            'isSaved' => ! is_null($itemObj->saved_at),
            'isSourceFavorited' => $this->cachedSourceMetadata['is_favorite'],
            'isSourceDisabled' => $this->cachedSourceMetadata['is_disabled'],
            'isSourceWatched' => $this->cachedSourceMetadata['is_watched'] ?? false,
            'sourceId' => $this->sourceId,
            'sourceSlug' => $this->cachedSourceMetadata['slug'],
            'isNavigation' => $isNavigation,
            'direction' => $direction,
            'hasPrev' => $this->currentIndex > 0,
            'hasNext' => $this->currentIndex !== -1 && $this->currentIndex < $this->getFlattenedUpdates()->count() - 1,
        ];

        // Sync metadata if the client layer is already open instead of pushing a duplicate layer.
        $this->dispatch($fromClient ? 'ui.stack.sync-metadata' : 'ui.stack.push', $payload);

        $this->isProcessing = false;
    }

    #[On('business.list.status.changed')]
    #[On('business.source.marked_read')]
    public function handleBusinessStatusChanged(): void
    {
        $this->refreshSource();
        $this->loadInitialUpdates();
    }

    protected function refreshSource(): void
    {
        $this->source = Source::forUser(auth()->id())->find($this->sourceId);
        $metrics = $this->resolveMetricsForSource($this->sourceId);
        $this->source = SourceDTO::fromModel($this->source, $metrics)->toArray();
        $this->cachedSourceMetadata = null;
    }
}
