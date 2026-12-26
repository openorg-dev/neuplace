<?php

namespace App\Livewire;

use App\Domain\Updates\DTO\UpdateDTO;
use App\Exceptions\RateLimitException;
use App\Http\Requests\SearchRequest;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Services\Viewer\SourcePayloadBuilder;
use App\Support\EmailRenderUrl;
use App\Support\OriginalUrl;
use App\Traits\DispatchableNotifications;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class GlobalSearch extends Component
{
    use DispatchableNotifications, WithAuthorizationChecks;

    public $query = '';

    public array $sources = [];

    public $updates = [];

    public $from = '';

    public $sourceId = null;

    public $sourceName = null;

    public ?string $initialDeepLinkId = null;

    public $isSearching = false;

    public int $totalSourcesCount = 0;

    // Pagination State
    public int $perPage = 10;

    public int $page = 1;

    public int $totalUpdatesCount = 0;

    public bool $hasMoreUpdates = false;

    public $currentViewId = null;

    public bool $isProcessing = false;

    public function mount($query = null, $from = null, $sourceId = null, $sourceName = null, $initialDeepLinkId = null)
    {
        Log::debug('[GlobalSearch] mount started', [
            'query_prop' => $query,
            'from_prop' => $from,
            'initialDeepLinkId' => $initialDeepLinkId,
            'url_q' => request()->query('q'),
        ]);

        try {
            // Default to global search (Ignore context from background for cleaner experience)
            $this->sourceId = $sourceId ?? null;
            $this->sourceName = $sourceName ?? null;
            $this->from = empty($from) ? ($this->sourceId ? 'sources' : '') : $from;
            $this->query = $query ?? request()->query('q', '');

            if ($this->query) {
                $this->updatedQuery();
            }

            if ($initialDeepLinkId) {
                $this->initialDeepLinkId = $initialDeepLinkId;
                $this->syncDeepLinkMetadata();
            }
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] CRITICAL ERROR during mount', ['error' => $e->getMessage()]);
            $this->dispatchFailed('This action could not be completed.', [], 'system.init.failed', null, ['code' => 'ACTION_FAILED']);
        }
    }

    public function updatedQuery()
    {
        // Sanitize and check length without modifying the public property directly
        // This prevents '@entangle' from erasing spaces as the user types.
        $trimmedQuery = trim(strip_tags($this->query));

        if ($trimmedQuery === '' || strlen($trimmedQuery) < 3) {
            $this->resetValidation('query');
            $this->reset(['sources', 'updates', 'page', 'hasMoreUpdates', 'totalUpdatesCount']);

            return;
        }

        try {
            // 🛡️ SECURITY: SEARCH RATE LIMIT
            $this->checkRateLimit('global-search', maxAttempts: 30, decaySeconds: 60);

            $rules = (new SearchRequest)->rules()['query'];

            try {
                validator(
                    ['query' => $trimmedQuery],
                    ['query' => $rules]
                )->validate();

                $this->resetValidation('query');
            } catch (ValidationException $e) {
                $this->addError('query', $e->validator->errors()->first('query'));

                $this->reset(['sources', 'updates']);

                return;
            }

            $this->page = 1;
            $this->hasMoreUpdates = false;
            $this->isSearching = true;

            $this->dispatch('search-context-updated', from: $this->from, query: $trimmedQuery);

            // Omit the Sources list when searching inside a specific source.
            if (! $this->from || $this->from === 'channels' || ($this->from === 'sources' && ! $this->sourceId)) {
                $this->fetchSources($trimmedQuery);
            } else {
                $this->sources = [];
            }

            // 2. UPDATES
            if (! $this->from || in_array($this->from, ['updates', 'recently-read', 'saved', 'trash', 'sources'])) {
                $this->updates = $this->fetchUpdates($this->page, $trimmedQuery);
            } else {
                $this->updates = [];
            }

            $this->syncDeepLinkMetadata();
        } catch (RateLimitException $e) {
            Log::warning('[GlobalSearch] Rate limit exceeded', [
                'user_id' => Auth::id(),
                'available_in' => $e->getSecondsUntilRetry(),
            ]);
            $this->dispatchFailed('Too many attempts. Please try again later.', [], 'search.rate_limited', null, [
                'code' => 'TOO_MANY_ATTEMPTS',
                'retry_after' => $e->getSecondsUntilRetry(),
            ]);
            $this->reset(['sources', 'updates']);
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] Search failed', ['error' => $e->getMessage(), 'query' => $trimmedQuery]);
            $this->dispatchFailed('This action could not be completed.', [], 'search.failed', null, ['code' => 'ACTION_FAILED']);
            $this->reset(['sources', 'updates']);
        } finally {
            $this->isSearching = false;
        }
    }

    public function updatedFrom()
    {
        $this->updatedQuery();
    }

    public function loadMore()
    {
        if (! $this->hasMoreUpdates) {
            return;
        }

        try {
            $this->page++;
            $newUpdates = $this->fetchUpdates($this->page, $this->query);

            if (is_array($newUpdates)) {
                $this->updates = array_merge($this->updates, $newUpdates);
            }
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] loadMore failed', ['error' => $e->getMessage()]);
            $this->dispatchFailed('This action could not be completed.', [], 'search.pagination.failed', null, ['code' => 'ACTION_FAILED']);
        }
    }

    // --- YARDIMCI DATA METODLARI ---

    protected function syncDeepLinkMetadata(): void
    {
        try {
            $targetId = $this->initialDeepLinkId;
            Log::debug('[GlobalSearch] syncDeepLinkMetadata started', [
                'targetId' => $targetId,
                'hasUpdates' => ! empty($this->updates),
                'updateCount' => count($this->updates),
            ]);

            if (! $targetId || empty($this->updates)) {
                return;
            }

            $allPublicIds = array_column($this->updates, 'public_id');
            $allIds = array_column($this->updates, 'id');

            // Try finding by publicId first, then by database ID
            $index = array_search($targetId, $allPublicIds);
            if ($index === false) {
                $index = array_search($targetId, $allIds);
            }

            if ($index !== false) {
                $foundId = $this->updates[$index]['id'] ?? null;
                if (! $foundId) {
                    return;
                }

                if (! $this->currentViewId || $this->currentViewId != $foundId) {
                    Log::info('[GlobalSearch] syncDeepLinkMetadata updating currentViewId', ['id' => $foundId]);
                    $this->currentViewId = $foundId;
                }

                $this->dispatch(
                    'ui.stack.sync-metadata',
                    publicId: $this->updates[$index]['public_id'] ?? $targetId,
                    hasNext: $index < count($this->updates) - 1,
                    hasPrev: $index > 0
                );
            }
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] syncDeepLinkMetadata failed', ['error' => $e->getMessage()]);
        }
    }

    private function fetchSources($query = null)
    {
        try {
            $query = $query ?? trim(strip_tags($this->query));
            $limit = ($this->from === 'sources' || $this->from === 'channels') ? 50 : 10;

            $paginator = Source::search($query)
                ->query(fn ($q) => $q->whereHas('userSettings', fn ($sq) => $sq->where('user_id', Auth::id()))
                    ->withLastEmailSent(Auth::id())
                    ->with(['userSettings' => fn ($sq) => $sq->where('user_id', Auth::id())]))
                ->paginate($limit);

            $this->totalSourcesCount = $paginator->total();

            $this->sources = $paginator->getCollection()
                ->map(fn ($s) => $this->normalizeSource($s))
                ->toArray();
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] fetchSources error', ['error' => $e->getMessage()]);
            $this->sources = [];
            $this->totalSourcesCount = 0;
        }
    }

    private function fetchUpdates($page, $query = null)
    {
        try {
            $query = $query ?? trim(strip_tags($this->query));

            Log::debug('[GlobalSearch] fetchUpdates started', [
                'query' => $query,
                'from' => $this->from,
                'sourceId' => $this->sourceId,
                'page' => $page,
            ]);

            $search = ExtractedEmail::search($query);

            // Apply Soft Deletes filter at Scout level if supported, else handle in query
            if ($this->from === 'trash') {
                $search->withTrashed();
            }

            $search->where('user_id', Auth::id());

            Log::info('[GlobalSearch] fetchUpdates filtering state', [
                'from' => $this->from,
                'sourceId' => $this->sourceId,
                'sourceIdType' => gettype($this->sourceId),
            ]);

            if ($this->from) {
                switch ($this->from) {
                    case 'sources':
                    case 'channels':
                        if ($this->sourceId) {
                            $search->where('source_id', (int) $this->sourceId);
                        }
                        break;
                    case 'saved':
                        $search->where('is_saved', true);
                        break;
                    case 'recently-read':
                        $search->where('is_read', true);
                        break;
                    case 'trash':
                        // Handled by withTrashed() and database query below for precision
                        break;
                    case 'updates':
                        // Do not restrict to unread/unsaved here, allow searching all updates
                        break;
                }
            }

            // Database level refinements (Precise Soft Delete filtering and Eager Loading)
            $search->query(function ($q) {
                $q->with(['source.userSettings' => fn ($sq) => $sq->where('user_id', Auth::id())]);

                if ($this->from === 'trash') {
                    $q->onlyTrashed();
                }
            });

            $paginator = $search->paginate($this->perPage, 'page', $page);
            $this->totalUpdatesCount = $paginator->total();
            $this->hasMoreUpdates = $paginator->hasMorePages();

            $items = collect($paginator->items());

            $userForDto = Auth::user();
            $tz = $userForDto?->timezone ?? 'UTC';
            $stripEmojis = $userForDto?->preferences['appearance']['strip_emojis'] ?? false;

            return $items
                ->map(fn ($u) => UpdateDTO::fromModel($u, null, $tz, $stripEmojis)->toArray())
                ->toArray();
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] fetchUpdates error', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * -----------------------------------------------
     *  SOURCE NORMALIZER
     * -----------------------------------------------
     */
    protected function normalizeSource(Source $source): array
    {
        $settings = $source->userSetting(Auth::id());

        return [
            'id' => $source->id,
            'source_name' => $source->source_name,
            'slug' => $source->slug,
            'primary_domain' => $source->primary_domain,
            'source_icon' => $source->source_icon,
            'latest_sent_at' => $source->last_email_sent,
            'is_favorite' => (bool) ($settings?->is_favorite),
            'is_disabled' => $source->status === 'disabled' || $settings?->status === 'disabled',
            'status' => $source->status,
            'watchlist_type' => $settings?->watchlist_type,
            'unread_count' => $source->unread_count ?? 0,
            'is_new' => $source->is_new,
            // Include tagging fields so search results show why a topic/purpose match appeared.
            'status_tagging' => $source->status_tagging,
            'topic' => $source->topic,
            'purpose' => $source->purpose,
            'setting' => [
                'custom_name' => $settings?->custom_name,
                'custom_domain' => $settings?->custom_domain,
            ],
        ];
    }

    #[On('viewer-next')]
    public function viewerNext($context = null, $payload = [])
    {
        $start = microtime(true);
        // Normalize target context from Livewire event payload
        $targetContext = is_array($context) ? ($context['context'] ?? null) : ($context ?? $payload['context'] ?? null);

        Log::debug('[GlobalSearch] DIAGNOSTIC: viewer-next triggered', [
            'payload_context' => $targetContext,
            'isProcessing' => $this->isProcessing,
            'microtime' => $start,
        ]);

        if ($this->isProcessing) {
            Log::warning('[GlobalSearch] viewer-next ABORTED: already processing');

            return;
        }

        if (! $targetContext || $targetContext !== 'search') {
            Log::debug("[GlobalSearch] viewer-next SKIPPED: context mismatch. Target: {$targetContext}");

            return;
        }

        $this->isProcessing = true;
        try {
            $this->navigate('next');
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] viewer-next EXCEPTION', ['error' => $e->getMessage()]);
        } finally {
            $this->isProcessing = false;
        }
    }

    #[On('viewer-prev')]
    public function viewerPrev($context = null, $payload = [])
    {
        $start = microtime(true);
        // Normalize target context from Livewire event payload
        $targetContext = is_array($context) ? ($context['context'] ?? null) : ($context ?? $payload['context'] ?? null);

        Log::debug('[GlobalSearch] DIAGNOSTIC: viewer-prev triggered', [
            'targetContext' => $targetContext,
            'microtime' => $start,
        ]);

        if (! $targetContext || $targetContext !== 'search') {
            Log::debug("[GlobalSearch] viewer-prev SKIPPED: context mismatch. Target: {$targetContext}");

            return;
        }

        if ($this->isProcessing) {
            Log::warning('[GlobalSearch] viewer-prev ABORTED: already processing');

            return;
        }

        $this->isProcessing = true;
        try {
            $this->navigate('prev');
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] viewer-prev EXCEPTION', ['error' => $e->getMessage()]);
        } finally {
            $this->isProcessing = false;
        }
    }

    private function navigate($direction)
    {
        Log::info('[GlobalSearch] navigate execution started', [
            'direction' => $direction,
            'currentViewId' => $this->currentViewId,
            'updateCount' => count($this->updates),
        ]);

        if (empty($this->updates)) {
            Log::warning('[GlobalSearch] navigate failed: updates collection is empty');

            return;
        }

        $ids = array_column($this->updates, 'id');
        $currentIndex = array_search($this->currentViewId, $ids);

        Log::info('[GlobalSearch] index calculation', [
            'foundIndex' => $currentIndex,
            'totalIds' => count($ids),
        ]);

        if ($currentIndex === false) {
            $currentIndex = -1;
        }

        $newIndex = $direction === 'next' ? $currentIndex + 1 : $currentIndex - 1;

        if ($newIndex >= 0 && $newIndex < count($this->updates)) {

            $nextItem = $this->updates[$newIndex];

            $this->currentViewId = $nextItem['id'];
            $this->initialDeepLinkId = $nextItem['public_id'];

            try {
                Log::info('[GlobalSearch] navigation successful', [
                    'newId' => $this->currentViewId,
                    'newPublicId' => $this->initialDeepLinkId,
                ]);

                // Metadata
                $hasPrev = $newIndex > 0;
                $hasNext = $newIndex < count($this->updates) - 1;

                Log::debug('[GlobalSearch] DIAGNOSTIC: Triggering dispatchGlobalViewer');
                $this->dispatchGlobalViewer($nextItem, $direction, $hasPrev, $hasNext);
            } catch (\Throwable $e) {
                Log::error('[GlobalSearch] CRITICAL ERROR during navigation', [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                $this->dispatchFailed('This action could not be completed.', [], 'viewer.navigation.failed', null, [
                    'code' => 'ACTION_FAILED',
                    'original_error' => $e->getMessage(),
                    'context' => 'search',
                    'query' => $this->query,
                ]);
                $this->dispatch('ui.stack.unlock');
            }
        }
    }

    public function selectItem($id)
    {
        Log::info('[GlobalSearch] selectItem called', ['id' => $id]);
        $this->currentViewId = $id;

        $ids = array_column($this->updates, 'id');
        $idx = array_search($id, $ids);
        if ($idx !== false) {
            $this->initialDeepLinkId = $this->updates[$idx]['public_id'];
        }
    }

    public function selectListItem(int|string $id, ?string $section = null, bool $fromClient = false): void
    {
        if ($fromClient) {
            $this->skipRender();
        }

        $this->selectItem($id);

        // Find the item in our loaded $updates array
        $ids = array_column($this->updates, 'id');
        $index = array_search($id, $ids);

        if ($index !== false) {
            $itemArray = $this->updates[$index];
            $this->dispatchGlobalViewer($itemArray, null, null, null, $fromClient);
        } elseif ($fromClient) {
            $this->dispatch('ui.stack.selection-failed', id: (int) $id);
        }
    }

    private function dispatchGlobalViewer($itemArray, $direction = null, $hasPrev = null, $hasNext = null, bool $fromClient = false)
    {
        try {
            Log::debug('[GlobalSearch] DIAGNOSTIC: dispatchGlobalViewer starting', ['id' => $itemArray['id']]);

            // Fetch fresh model scoped to the authenticated user.
            try {
                // 🛡️ SECURITY: POLICY CHECK
                $this->authorizeAction(ExtractedEmail::class, $itemArray['id'], 'view');

                $freshModel = ExtractedEmail::with('source')
                    ->withTrashed() // 👈 Hardened: Allow resolution even if item was trashed/in-trash
                    ->where('user_id', Auth::id())
                    ->find($itemArray['id']);
            } catch (AuthorizationException $e) {
                throw $e; // Re-throw to catch block below
            } catch (ModelNotFoundException $e) {
                $freshModel = null;
            }

            if (! $freshModel) {
                Log::warning('[GlobalSearch] DIAGNOSTIC: Model resolution failed (not found)', ['id' => $itemArray['id']]);
                $this->dispatchFailed('The requested resource could not be found.', [], 'viewer.email.not_found', null, [
                    'code' => 'NOT_FOUND',
                    'attempted_id' => $itemArray['id'],
                    'direction' => $direction,
                    'context' => 'search',
                ]);
                $this->dispatch('ui.stack.unlock');
                if ($fromClient) {
                    $this->dispatch('ui.stack.selection-failed', id: (int) $itemArray['id']);
                }

                return;
            }

            Log::debug('[GlobalSearch] DIAGNOSTIC: Model resolved successfully', ['id' => $freshModel->id]);

            if ($hasPrev === null || $hasNext === null) {
                $allIds = array_column($this->updates, 'id');
                $currentIndex = array_search($itemArray['id'], $allIds);

                $hasPrev = false;
                $hasNext = false;

                if ($currentIndex !== false) {
                    $hasPrev = $currentIndex > 0;
                    $hasNext = $currentIndex < (count($this->updates) - 1);
                }
            }

            // 3. Transform via DTO (Standardized)
            $userForDto = Auth::user();
            $tz = $userForDto?->timezone ?? 'UTC';
            $stripEmojis = $userForDto?->preferences['appearance']['strip_emojis'] ?? false;
            $updateData = UpdateDTO::fromModel($freshModel, null, $tz, $stripEmojis)->toArray();

            $renderParams = ['email' => $freshModel->public_id];
            if ($this->query) {
                $renderParams['q'] = $this->query;
            }

            $startTime = microtime(true);

            $payload = SourcePayloadBuilder::build($updateData['source_id'], [
                'type' => 'iframe',
                'title' => $updateData['subject'],
                'id' => $updateData['id'],
                'publicId' => $updateData['public_id'],
                'formatted_date' => $updateData['formatted_date'] ?? null,
                'context' => 'search',
                'url' => EmailRenderUrl::generate($renderParams['email'], auth()->id()),
                'originalUrl' => OriginalUrl::forPublicId($updateData['public_id']),
                'isSaved' => $updateData['is_saved'],
                'isNavigation' => $direction !== null,
                'direction' => $direction,
                'hasPrev' => $hasPrev,
                'hasNext' => $hasNext,
            ]);

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            Log::debug('[GlobalSearch] DIAGNOSTIC: OUTGOING payload', [
                'currentIndex' => $currentIndex,
                'duration_ms' => $duration,
                'server_time' => microtime(true),
            ]);

            $payload['server_timestamp'] = microtime(true);

            if ($fromClient) {
                $this->dispatch('ui.stack.sync-metadata', $payload);
            } else {
                $this->dispatch('ui.stack.push', $payload);
            }
        } catch (AuthorizationException $e) {
            Log::warning('[GlobalSearch] Unauthorized access attempt', [
                'user_id' => Auth::id(),
                'email_id' => $itemArray['id'] ?? null,
            ]);
            $this->dispatchFailed('You are not authorized to perform this action.', [], 'viewer.unauthorized', null, ['code' => 'UNAUTHORIZED']);
            $this->dispatch('ui.stack.unlock');
            if ($fromClient) {
                $this->dispatch('ui.stack.selection-failed', id: (int) ($itemArray['id'] ?? 0));
            }
        } catch (\Throwable $e) {
            Log::error('[GlobalSearch] ERROR in dispatchGlobalViewer', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->dispatchFailed('This action could not be completed.', [], 'viewer.render.failed', null, [
                'code' => 'ACTION_FAILED',
                'error' => $e->getMessage(),
                'email_id' => $itemArray['id'] ?? null,
            ]);
            $this->dispatch('ui.stack.unlock'); // Sigorta
        }
    }

    public function getIsSearchingProperty()
    {
        return strlen($this->query) >= 3;
    }

    public function getResultsTitleProperty()
    {
        if (! $this->from) {
            return 'Updates';
        }

        switch ($this->from) {
            case 'updates':
                return 'updates';
            case 'channels':
                return 'sources';
            case 'recently-read':
                return 'recently read';
            case 'saved':
                return 'saved items';
            case 'trash':
                return 'trash';
            case 'sources':
                return $this->sourceName ?? 'Source Updates';
            default:
                return ucfirst($this->from);
        }
    }

    public function render()
    {
        return view('livewire.global-search');
    }
}
