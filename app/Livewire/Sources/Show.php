<?php

namespace App\Livewire\Sources;

use App\Domain\Sources\DTO\SourceDTO;
use App\Domain\Updates\BurstGrouper;
use App\Livewire\BaseUpdates;
use App\Models\Source;
use App\Services\UserSourceSettingService;
use App\Traits\Sources\HasRelatedSources;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;

class Show extends BaseUpdates
{
    use HasRelatedSources;

    public Source $sourceModel;

    /** Normalized state for the UI. */
    public array $sourceData = [];

    public ?int $sourceId = null;

    protected $listeners = [
        'gmailSyncCompleted' => 'handleSyncCompleted',
    ];

    /**
     * Computed properties to minimize state bloat.
     */
    public function getTitleProperty(): string
    {
        return 'Source Updates';
    }

    public function getIconProperty(): string
    {
        return 'lightning';
    }

    public function getTimestampFieldProperty(): string
    {
        return 'sent_at';
    }

    public function getForceReadProperty(): bool
    {
        return true;
    }

    public function getShowAvatarProperty(): bool
    {
        return false;
    }

    public function getShowSenderNameProperty(): bool
    {
        return false;
    }

    /**
     * Optional parameter for compatibility with BaseUpdates::mount()
     */
    public function mount(?Source $source = null): void
    {
        try {
            if ($source) {
                // Eager load relations to prevent N+1 issues
                $this->sourceModel = Source::query()
                    ->withLastEmailSent((int) Auth::id())
                    ->with(['userSettings' => fn ($q) => $q->where('user_id', Auth::id())])
                    ->findOrFail($source->id);
            }

            $this->authorize('view', $this->sourceModel);

            $this->sourceId = $this->sourceModel->id;

            // Resets the sidebar "new updates" indicator based on this visit.
            app(UserSourceSettingService::class)->markViewed(Auth::id(), $this->sourceId);
            $this->sourceData = $this->normalizeSource($this->sourceModel);

            $this->config['collectionItemType'] = 'sources';
            $this->enableTodaySection('What\'s new today', 24);
            $this->dispatch('register-sync-listener');

            parent::mount();
        } catch (\Throwable $e) {
            $this->handleException($e, 'SourceUpdates mount failed', [
                'source_id' => $this->sourceModel->id ?? null,
                'method' => __METHOD__,
            ]);
        }
    }

    protected function loadUpdates(int $page, int $perPage): Collection
    {
        $userId = Auth::id();

        try {
            if (! $userId) {
                Log::warning('[SourceUpdates] loadUpdates called without authenticated user');

                return collect();
            }

            if (empty($this->search) || strlen($this->search) < 3) {
                $paginator = $this->updateService->getSourceUpdates(
                    auth()->id(),
                    $this->sourceId,
                    $page,
                    $perPage,
                    $this->showUnreadOnly
                );

                $this->lastPage = $paginator->lastPage();
                $this->totalCount = $paginator->total();

                return collect($paginator->items());
            }

            $paginator = $this->searchService->updates()
                ->searchSourceUpdates(
                    userId: $userId,
                    sourceId: $this->sourceId,
                    search: $this->search,
                    page: $page,
                    perPage: $perPage,
                    unreadOnly: $this->showUnreadOnly
                );

            $this->lastPage = $paginator->lastPage();
            $this->totalCount = $paginator->total();

            return $paginator->getCollection();
        } catch (\Throwable $e) {
            $this->handleException(
                $e,
                'SourceUpdates loadUpdates failed',
                [
                    'source_id' => $this->sourceId,
                    'page' => $page,
                ]
            );

            return collect();
        }
    }

    protected function normalizeSource(Source $source): array
    {
        $metrics = $this->resolveMetricsForSource($source->id);

        return SourceDTO::fromModel($source, $metrics)->toArray();
    }

    /**
     * Sync handler for the source update list.
     */
    public function handleSyncCompleted(int $userId, array $stats, array $affectedSourceIds)
    {
        if (
            empty($affectedSourceIds) ||
            ! in_array($this->sourceId, $affectedSourceIds, true)
        ) {
            return;
        }

        if (($stats['new_updates'] ?? 0) === 0) {
            return;
        }

        $this->prependNewUpdates();
    }

    /**
     * Query context for SourceUpdates.
     */
    protected function getPrependQueryContext(): array
    {
        return [
            'type' => 'source',
            'source_id' => $this->sourceId,
        ];
    }

    /**
     * Resolves the layout based on route defaults.
     */
    protected function resolveLayout(): string
    {
        $layoutMode = request()->route()?->defaults['layout'] ?? 'app';

        return "components.layouts.$layoutMode";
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
        return $this->renderWithInfiniteScroll(
            'livewire.sources.viewer-list',
            [
                'groupedUpdates' => $this->groupedUpdates,
                'collectionItemType' => 'updates',
                'source' => $this->sourceData,
                'totalCount' => $this->totalCount,
                'title' => $this->title,
                'icon' => $this->icon,
                'timestampField' => $this->timestampField,
                'forceRead' => $this->forceRead,
                'showAvatar' => $this->showAvatar,
                'showSenderName' => $this->showSenderName,
            ]
        )->layout($this->resolveLayout());
    }
}
