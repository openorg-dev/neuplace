<?php

declare(strict_types=1);

namespace App\Livewire\Topics;

use App\Domain\Updates\BurstGrouper;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Livewire\BaseUpdates;
use App\Services\Tagging\TaggingVocabulary;
use App\Support\EmailRenderUrl;
use App\Support\OriginalUrl;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/**
 * All updates for a topic in a single list.
 * Reuses the source list mechanics but queries by topic instead of source.
 */
class TopicList extends BaseUpdates
{
    public string $topic = '';

    public ?string $initialDeepLinkId = null;

    public ?string $layerKey = null;

    public function mount(string $topic = '', ?string $initialDeepLinkId = null): void
    {
        $this->layerKey = request('layerKey');
        $this->topic = $topic;
        $this->initialDeepLinkId = $initialDeepLinkId;

        $this->config['collectionItemType'] = 'updates';
        $this->timestampField = 'sent_at';

        $this->enableTodaySection('Today', 24);

        parent::mount();

        // Reset navigation state each time the layer opens.
        $this->navigationIds = [];
        $this->currentIndex = -1;
    }

    /**
     * Display label from config/tagging.php, or null if the key is no longer listed.
     */
    public function topicLabel(): ?string
    {
        return $this->topic !== '' ? app(TaggingVocabulary::class)->tagLabel($this->topic) : null;
    }

    /**
     * Phosphor icon name without the 'phosphor-' prefix as expected by viewer-list.
     */
    public function topicIcon(): string
    {
        return Str::after(app(TaggingVocabulary::class)->tagIcon($this->topic), 'phosphor-');
    }

    /**
     * Unread count (every source, including disabled ones, as the list below) and sources active
     * this week (active sources only, as the "Top topics" strip).
     *
     * @return array{unread: int, sources: int, faces: array<int, array{name: string, domain: ?string, avatar: ?string}>}
     */
    public function topicSummary(): array
    {
        $userId = Auth::id();

        $week = collect($this->updateService->getActiveTags($userId, limit: PHP_INT_MAX))
            ->firstWhere('key', $this->topic);

        return [
            'unread' => $this->updateService->getTopicUpdates($userId, $this->topic, 1, 1, true)->total(),
            'sources' => $week['sources'] ?? 0,
            'faces' => $week['faces'] ?? [],
        ];
    }

    #[On('business.list.status.changed')]
    public function handleListStatusChanged(?string $action = null): void
    {
        if (in_array($action, ['items_mute_toggled', 'items_disable_toggled'], true)) {
            return;
        }
    }

    protected function loadUpdates(int $page = 1, int $perPage = 20): Collection
    {
        $paginator = $this->updateService->getTopicUpdates(
            Auth::id(),
            $this->topic,
            $page,
            $perPage,
            $this->showUnreadOnly,
        );

        $this->lastPage = $paginator->lastPage();
        $this->totalCount = $paginator->total();

        $user = Auth::user();
        $timezone = $user?->timezone ?? 'UTC';
        $stripEmojis = (bool) ($user?->preferences['appearance']['strip_emojis'] ?? false);

        return collect($paginator->items())->map(
            fn ($item) => UpdateDTO::fromModel($item, null, $timezone, $stripEmojis)->toLeanArray()
        );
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
        return $this->renderWithInfiniteScroll('livewire.topics.topic-list', [
            'groupedUpdates' => $this->groupedUpdates,
            'collectionItemType' => 'updates',
            'topicLabel' => $this->topicLabel(),
            'topicIcon' => $this->topicIcon(),
            'topicSummary' => $this->topicSummary(),
            'totalCount' => $this->totalCount,
            'viewMode' => 'list',
        ]);
    }

    protected function onItemSelected($item, bool $fromClient = false)
    {
        $this->pushToViewer($item, false, null, $fromClient);
    }

    protected function onItemNavigated($item, $direction)
    {
        $this->pushToViewer($item, true, $direction);
    }

    /**
     * Unlike source lists where metadata is shared across rows, each row here may belong
     * to a different source so metadata is read from the row itself.
     */
    private function pushToViewer(mixed $item, bool $isNavigation, ?string $direction = null, bool $fromClient = false): void
    {
        $item = is_array($item) ? (object) $item : $item;
        $source = (array) ($item->source ?? []);

        // Sync metadata if the client layer is already open instead of pushing a duplicate layer.
        $this->dispatch($fromClient ? 'ui.stack.sync-metadata' : 'ui.stack.push', [
            'type' => 'iframe',
            'id' => $item->id,
            'publicId' => $item->public_id,
            'formatted_date' => $item->formatted_date ?? null,
            'context' => 'updates',
            'url' => EmailRenderUrl::generate($item->public_id, Auth::id()),
            'originalUrl' => OriginalUrl::forPublicId($item->public_id),
            'title' => $item->subject,
            'source' => [
                'id' => $source['id'] ?? null,
                'name' => $source['name'] ?? 'Source',
                'domain' => $source['domain'] ?? '',
                'slug' => $source['slug'] ?? null,
                'avatar_url' => $source['avatar_url'] ?? null,
                'primary_domain' => $source['primary_domain'] ?? null,
                'source_type' => $item->source_type ?? null,
                'origin' => $source['origin'] ?? null,
                'tag' => app(TaggingVocabulary::class)->displayTagFor(
                    $source['topic'] ?? null,
                    $source['purpose'] ?? null,
                    $source['status_tagging'] ?? null,
                    Auth::user(),
                ),
                'metrics' => [
                    'unread_count' => $source['unread_count'] ?? 0,
                    'total_count' => $source['total_count'] ?? 0,
                ],
            ],
            'isSaved' => ! is_null($item->saved_at ?? null),
            'isSourceFavorited' => $source['is_favorite'] ?? false,
            'isSourceDisabled' => $source['is_disabled'] ?? false,
            'isSourceWatched' => ($source['watchlist_type'] ?? null) !== null,
            'sourceId' => $source['id'] ?? null,
            'sourceSlug' => $source['slug'] ?? null,
            'isNavigation' => $isNavigation,
            'direction' => $direction,
            'hasPrev' => $this->currentIndex > 0,
            'hasNext' => $this->currentIndex !== -1 && $this->currentIndex < $this->getFlattenedUpdates()->count() - 1,
        ]);

        $this->isProcessing = false;
    }
}
