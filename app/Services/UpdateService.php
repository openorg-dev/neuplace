<?php

namespace App\Services;

use App\Cache\ActiveTagsCache;
use App\Contracts\UpdateQueryService;
use App\Domain\Updates\DTO\UpdateOptions;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesRead;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Services\Search\UpdateSearchService;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UpdateService implements UpdateQueryService
{
    public function __construct(
        private UpdateSearchService $searchService,
        private SourceService $sourceService
    ) {}

    public function searchUserUpdates(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20,
        bool $unreadOnly = false
    ): LengthAwarePaginator {
        return $this->searchService->searchUserUpdates(
            $userId,
            $search,
            $page,
            $perPage,
            $unreadOnly
        );
    }

    public function getUnreadCount(int $userId): int
    {
        return self::memoizedUnreadCount($userId);
    }

    public function getUnreadWeeklyDelta(int $userId): ?int
    {
        $cutoff = now()->subDays(7);

        $query = $this->queryForUpdates($userId)
            ->reorder()
            ->where('sent_at', '<=', $cutoff)
            ->toBase();

        $query->columns = [];

        $stats = $query
            ->selectRaw('COUNT(*) as total_then')
            ->selectRaw('SUM(CASE WHEN read_at IS NULL OR read_at > ? THEN 1 ELSE 0 END) as unread_then', [$cutoff])
            ->first();

        $totalThen = (int) ($stats->total_then ?? 0);
        if ($totalThen === 0) {
            return null;
        }

        $unreadThen = (int) ($stats->unread_then ?? 0);

        return $this->getUnreadCount($userId) - $unreadThen;
    }

    private static function memoizedUnreadCount(int $userId): int
    {
        return once(fn () => app(self::class)->queryForUpdates($userId)
            ->whereNull('read_at')
            ->count());
    }

    public function getSavedCount(int $userId): int
    {
        return ExtractedEmail::where('user_id', $userId)
            ->whereNotNull('saved_at')
            ->count();
    }

    public function getTotalCount(int $userId): int
    {
        return $this->queryForUpdates($userId)->count();
    }

    public function getFavoritesUnreadIds(int $userId): array
    {
        return ExtractedEmail::where('user_id', $userId)
            ->isUnread()
            ->whereHas('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->where('is_favorite', true);
            })
            ->pluck('id')
            ->toArray();
    }

    /**
     * Unifies all update queries under a single contract.
     */
    public function forMode(int $userId, string $mode, UpdateOptions $options): Builder
    {
        $builder = match ($mode) {
            'saved' => $this->queryForSaved($userId),
            'recently-read' => $this->queryForRecentlyRead($userId),
            'trash' => $this->queryForTrash($userId),
            'favorites' => $this->queryForFavorites($userId),
            'watchlist' => $this->queryForWatchlist($userId),
            default => $this->queryForUpdates($userId),
        };

        // Refinement: Only apply the unread filter for the primary 'updates' feed.
        // Saved, Recently Read, Trash, and Watchlist should be immune to the global toggle
        // to ensure these pages always show the intended core collection.
        if (! $options->includeRead && ! in_array($mode, ['saved', 'recently-read', 'trash', 'watchlist'])) {
            $builder->whereNull('read_at');
        }

        if ($options->sourceType && $options->sourceType !== 'all') {
            $builder->where('source_type', $options->sourceType);
        }

        if ($options->limit > 0) {
            $builder->limit($options->limit);
        }

        return $builder;
    }

    public function queryForUpdates(int $userId): Builder
    {
        return ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with([
                'source' => fn ($q) => $q->withEngagementCounts($userId)
                    ->with([
                        'userSettings' => fn ($q2) => $q2->where('user_id', $userId)
                            ->whereNull('deleted_at'),
                    ]),
            ])
            ->where('user_id', $userId)
            ->whereNull('saved_at')
            ->whereDoesntHave('source.userSettings', function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->where('status', 'disabled')
                    ->whereNull('deleted_at');
            })
            ->orderBy('sent_at', 'desc');
    }

    public function queryForSaved(int $userId): Builder
    {
        return ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with(['source'])
            ->where('user_id', $userId)
            ->whereNotNull('saved_at')
            ->orderBy('saved_at', 'desc');
    }

    public function queryForRecentlyRead(int $userId): Builder
    {
        return ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with(['source'])
            ->where('user_id', $userId)
            ->whereNotNull('engaged_at')
            ->where('is_archived', '!=', 0)
            ->whereDoesntHave('source.userSettings', function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->where('status', 'disabled')
                    ->whereNull('deleted_at');
            })
            ->orderBy('engaged_at', 'desc');
    }

    public function getRecentlyReadUpdates(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        return $this->queryForRecentlyRead($userId)->paginate($perPage);
    }

    public function queryForTrash(int $userId): Builder
    {
        return ExtractedEmail::onlyTrashed()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with(['source'])
            ->where('user_id', $userId)
            ->orderBy('deleted_at', 'desc');
    }

    public function getSourceUpdates(int $userId, int $sourceId, int $page = 1, int $perPage = 20, bool $unreadOnly = false): LengthAwarePaginator
    {
        $query = ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $userId)
            ->where('source_id', $sourceId);

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        return $query->orderBy('sent_at', 'desc')->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * All updates for a topic across the user's sources (including the current source,
     * excluding disabled sources).
     */
    public function getTopicUpdates(int $userId, string $topic, int $page = 1, int $perPage = 20, bool $unreadOnly = false, ?int $excludeSourceId = null): LengthAwarePaginator
    {
        $query = ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $userId)
            ->whereHas('source', function ($q) use ($topic, $userId) {
                // Matches the tag shown in the UI (Source::shownUnderTag).
                $q->shownUnderTag($topic);

                $q->whereDoesntHave('userSettings', fn ($s) => $s->where('user_id', $userId)
                    ->where('status', 'disabled')
                    ->whereNull('deleted_at'));
            });

        if ($excludeSourceId !== null) {
            $query->where('source_id', '!=', $excludeSourceId);
        }

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        return $query->orderBy('sent_at', 'desc')->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Returns cached "Top topics" data, or empty if auto-tagging is disabled.
     *
     * @return array<int, array{key: string, label: string, sources: int, unread: int, faces: array<int, array{name: string, domain: ?string, avatar: ?string}>}>
     */
    public function activeTagsForUser(?User $user, int $days = 7, int $limit = 6): array
    {
        if (! $user || ! $user->usesAutoTagging()) {
            return [];
        }

        return ActiveTagsCache::remember(
            $user->id,
            fn () => $this->getActiveTags($user->id, $days, $limit),
        );
    }

    /**
     * Tags with updates from the most sources recently.
     *
     * Sorted by source count rather than message count so noisy sources do not
     * dominate. Excludes Uncategorized and disabled sources; `faces` are the
     * most recent senders shown next to the tag.
     *
     * @return array<int, array{key: string, label: string, sources: int, unread: int, faces: array<int, array{name: string, domain: ?string, avatar: ?string}>}>
     */
    public function getActiveTags(int $userId, int $days = 7, int $limit = 6): array
    {
        $vocabulary = app(TaggingVocabulary::class);

        $rows = ExtractedEmail::query()
            ->join('sources', 'sources.id', '=', 'extracted_emails.source_id')
            ->where('extracted_emails.user_id', $userId)
            ->where('extracted_emails.sent_at', '>=', now()->subDays($days))
            ->where(fn ($q) => $q->whereNotNull('sources.topic')->orWhereNotNull('sources.purpose'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('user_source_settings')
                ->whereColumn('user_source_settings.source_id', 'sources.id')
                ->where('user_source_settings.user_id', $userId)
                ->where('user_source_settings.status', 'disabled')
                ->whereNull('user_source_settings.deleted_at'))
            ->groupBy('sources.id', 'sources.topic', 'sources.purpose')
            ->select('sources.id', 'sources.topic', 'sources.purpose')
            ->selectRaw('SUM(extracted_emails.read_at IS NULL) as unread')
            ->selectRaw('MAX(extracted_emails.sent_at) as last_sent_at')
            ->orderByDesc('last_sent_at')
            ->toBase()
            ->get();

        $tags = [];

        foreach ($rows as $row) {
            $key = $vocabulary->displayTag($row->topic, $row->purpose);

            if ($key === null) {
                continue;
            }

            $tags[$key] ??= ['key' => $key, 'label' => $vocabulary->tagLabel($key), 'sources' => 0, 'unread' => 0, 'faces' => []];
            $tags[$key]['sources']++;
            $tags[$key]['unread'] += (int) $row->unread;

            // Candidate pool: sources without avatars are filtered out below.
            if (count($tags[$key]['faces']) < 12) {
                $tags[$key]['faces'][] = $row->id;
            }
        }

        usort($tags, fn ($a, $b) => [$b['sources'], $b['unread'], $a['label']] <=> [$a['sources'], $a['unread'], $b['label']]);

        return $this->withFaces(array_slice($tags, 0, $limit));
    }

    /**
     * Every tag carried by the sources the user follows, by name, including tags
     * without updates this week. Same shape and unread numbers as getActiveTags().
     * Uncategorized comes last, when some described sources have no tag.
     *
     * @return array<int, array{key: string, label: string, sources: int, unread: int, faces: array<int, array{name: string, domain: ?string, avatar: ?string}>}>
     */
    public function allTagsForUser(?User $user): array
    {
        if (! $user || ! $user->usesAutoTagging()) {
            return [];
        }

        $vocabulary = app(TaggingVocabulary::class);
        $tags = array_column($this->getActiveTags($user->id, limit: PHP_INT_MAX), null, 'key');
        $quiet = [];

        $sources = $this->followedTaggedSources($user->id)->orderByDesc('sources.last_activity_at')
            ->get(['sources.id', 'sources.topic', 'sources.purpose']);

        foreach ($sources as $source) {
            $key = $vocabulary->displayTag($source->topic, $source->purpose);

            if ($key === null || isset($tags[$key])) {
                continue;
            }

            $quiet[$key] ??= ['key' => $key, 'label' => $vocabulary->tagLabel($key), 'sources' => 0, 'unread' => 0, 'faces' => []];
            $quiet[$key]['sources']++;

            if (count($quiet[$key]['faces']) < 12) {
                $quiet[$key]['faces'][] = $source->id;
            }
        }

        return collect($tags)->concat($this->withFaces(array_values($quiet)))
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->concat($this->uncategorizedTag($user->id))
            ->values()
            ->all();
    }

    /**
     * The Uncategorized entry in the same shape as the other tags, or an empty list.
     */
    private function uncategorizedTag(int $userId): array
    {
        $ids = $this->followedUncategorizedSources($userId)->orderByDesc('sources.last_activity_at')->pluck('sources.id');

        if ($ids->isEmpty()) {
            return [];
        }

        return $this->withFaces([[
            'key' => TaggingVocabulary::UNCATEGORIZED,
            'label' => TaggingVocabulary::UNCATEGORIZED_LABEL,
            'sources' => $ids->count(),
            'unread' => ExtractedEmail::query()
                ->where('user_id', $userId)
                ->whereIn('source_id', $ids)
                ->where('sent_at', '>=', now()->subDays(7))
                ->whereNull('read_at')
                ->count(),
            'faces' => $ids->take(12)->all(),
        ]]);
    }

    /**
     * Number of tags allTagsForUser() would return, without loading them.
     */
    public function countTagsForUser(?User $user): int
    {
        if (! $user || ! $user->usesAutoTagging()) {
            return 0;
        }

        $vocabulary = app(TaggingVocabulary::class);

        return $this->followedTaggedSources($user->id)->distinct()
            ->get(['sources.topic', 'sources.purpose'])
            ->map(fn ($row) => $vocabulary->displayTag($row->topic, $row->purpose))
            ->filter()
            ->unique()
            ->count() + (int) $this->followedUncategorizedSources($user->id)->exists();
    }

    private function followedTaggedSources(int $userId): \Illuminate\Database\Query\Builder
    {
        return $this->followedActiveSources($userId)
            ->where(fn ($q) => $q->whereNotNull('sources.topic')->orWhereNotNull('sources.purpose'))
            ->toBase();
    }

    private function followedUncategorizedSources(int $userId): \Illuminate\Database\Query\Builder
    {
        return $this->followedActiveSources($userId)
            ->shownUnderTag(TaggingVocabulary::UNCATEGORIZED)
            ->toBase();
    }

    private function followedActiveSources(int $userId): Builder
    {
        return Source::query()
            ->whereHas('userSettings', fn ($q) => $q->where('user_id', $userId)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'disabled')));
    }

    /**
     * Replace the candidate source ids in `faces` with up to three displayable avatars.
     */
    private function withFaces(array $tags): array
    {
        // Load only sources for visible tags; avatar_url resolves channel icon first, then favicon.
        $sources = Source::whereIn('id', array_merge(...array_column($tags, 'faces')) ?: [0])->get()->keyBy('id');

        // Skip sources that only have an initial fallback so the strip shows real avatars.
        foreach ($tags as &$tag) {
            $tag['faces'] = array_slice(array_values(array_filter(array_map(
                fn (int $id) => ($source = $sources->get($id)) && $this->hasAvatarImage($source)
                  ? ['name' => $source->source_name, 'domain' => $source->primary_domain, 'avatar' => $source->avatar_url]
                  : null,
                $tag['faces'],
            ))), 0, 3);
        }
        unset($tag);

        return $tags;
    }

    /**
     * Whether the source has a displayable image (local channel icon or cached favicon).
     */
    private function hasAvatarImage(Source $source): bool
    {
        $url = $source->avatar_url;

        if (! $url) {
            return false;
        }

        if (str_starts_with($url, '/source-icons/')) {
            return file_exists(public_path(ltrim($url, '/')));
        }

        return true;
    }

    public function getLatestSourceUpdates(int $userId, int $sourceId, int $limit = 20): LengthAwarePaginator
    {
        return $this->getSourceUpdates($userId, $sourceId, 1, $limit);
    }

    public function queryForFavorites(int $userId): Builder
    {
        return ExtractedEmail::query()
            ->select([
                'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                'sender_email', 'subject', 'sent_at', 'read_at', 'engaged_at',
                'saved_at', 'deleted_at', 'original_url',
            ])
            ->with([
                'source' => fn ($q) => $q->withEngagementCounts($userId)
                    ->with([
                        'userSettings' => fn ($q2) => $q2->where('user_id', $userId),
                    ]),
            ])
            ->where('user_id', $userId)
            ->whereHas('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->where('is_favorite', true);
            })
            ->orderByDesc('sent_at');
    }

    public function queryForWatchlist(int $userId): Builder
    {
        $sourceIds = $this->activeWatchlistSourceIds($userId);

        $query = ExtractedEmail::query()
            ->select([
                'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                'sender_email', 'subject', 'sent_at', 'read_at', 'engaged_at',
                'saved_at', 'deleted_at', 'original_url',
            ])
            ->with([
                'source' => fn ($q) => $q->withEngagementCounts($userId)
                    ->with([
                        'userSettings' => fn ($q2) => $q2->where('user_id', $userId),
                    ]),
            ])
            ->where('user_id', $userId);

        if ($sourceIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('source_id', $sourceIds)
            ->orderByDesc('sent_at');
    }

    /**
     * @return array<int, int>
     */
    private function activeWatchlistSourceIds(int $userId): array
    {
        $engine = app(\App\Domain\Updates\SpotlightEngine::class);
        $watchedIds = $engine->getWatchlistSourceIds($userId);
        if ($watchedIds === []) {
            return [];
        }

        $disabledIds = $engine->getDisabledIds($userId);

        return $disabledIds === []
            ? $watchedIds
            : array_values(array_diff($watchedIds, $disabledIds));
    }

    public function getFavoriteUpdates(int $userId, int $page = 1, int $perPage = 20, bool $unreadOnly = false): LengthAwarePaginator
    {
        $query = ExtractedEmail::query()
            ->select([
                'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                'sender_email', 'subject', 'sent_at', 'read_at', 'engaged_at',
                'saved_at', 'deleted_at', 'original_url',
            ])
            ->with(['source'])
            ->where('user_id', $userId)
            ->whereHas('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->where('is_favorite', true);
            });

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        return $query->orderBy('sent_at', 'desc')->paginate($perPage, ['*'], 'page', $page);
    }

    public function getUpdatesAfterId(int $userId, int $lastId, int $limit = 20): Collection
    {
        return ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with(['source'])
            ->where('user_id', $userId)
            ->where('id', '>', $lastId)
            ->orderBy('id', 'asc')
            ->limit($limit)
            ->get();
    }

    public function markSourceAsRead(int $userId, int $sourceId): int
    {
        $count = ExtractedEmail::where('user_id', $userId)
            ->where('source_id', $sourceId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($count > 0) {
            \Illuminate\Support\Once::flush();
            UpdatesRead::dispatch($userId, 'source');
        }

        return $count;
    }

    public function markAllAsRead(int $userId): int
    {
        $count = ExtractedEmail::where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($count > 0) {
            \Illuminate\Support\Once::flush();
            UpdatesRead::dispatch($userId, 'all');
        }

        return $count;
    }

    public function markFavoritesAsRead(int $userId): int
    {
        $count = ExtractedEmail::where('user_id', $userId)
            ->isUnread()
            ->whereHas('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->where('is_favorite', true);
            })
            ->update(['read_at' => now()]);

        if ($count > 0) {
            \Illuminate\Support\Once::flush();
            UpdatesRead::dispatch($userId, 'favorites');
        }

        return $count;
    }

    public function markWatchlistAsRead(int $userId): int
    {
        $sourceIds = $this->activeWatchlistSourceIds($userId);
        if ($sourceIds === []) {
            return 0;
        }

        $count = ExtractedEmail::where('user_id', $userId)
            ->whereNull('read_at')
            ->whereIn('source_id', $sourceIds)
            ->update(['read_at' => now()]);

        if ($count > 0) {
            \Illuminate\Support\Once::flush();
            UpdatesRead::dispatch($userId, 'watchlist');
        }

        return $count;
    }

    /**
     * Toggle the saved status of an update (email).
     */
    public function toggleSaved(int $userId, int $updateId): array
    {
        try {
            return DB::transaction(function () use ($userId, $updateId) {
                $email = ExtractedEmail::query()
                    ->where('user_id', $userId)
                    ->where('id', $updateId)
                    ->firstOrFail();

                if ($email->saved_at) {
                    $email->saved_at = null;
                    $email->save();

                    return [
                        'success' => true,
                        'isSaved' => false,
                        'message' => 'Removed from saved',
                    ];
                }

                $email->saved_at = now();
                $email->save();

                return [
                    'success' => true,
                    'isSaved' => true,
                    'message' => 'Saved successfully',
                ];
            });
        } catch (\Throwable $e) {
            Log::error("Error toggling save for update {$updateId}: ".$e->getMessage());

            return [
                'success' => false,
                'isSaved' => null,
                'message' => 'Error toggling save status',
            ];
        }
    }

    public function getTrashCount(int $userId): int
    {
        return ExtractedEmail::onlyTrashed()
            ->where('user_id', $userId)
            ->count();
    }

    /**
     * Permanent delete all trashed updates for user
     */
    public function emptyTrash(int $userId): int
    {
        $count = ExtractedEmail::onlyTrashed()
            ->where('user_id', $userId)
            ->forceDelete();

        if ($count > 0) {
            UpdatesDeleted::dispatch($userId);
        }

        return $count;
    }

    public function spotlightCandidates(int $userId): Builder
    {
        return ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with([
                'source' => fn ($q) => $q->withEngagementCounts($userId)->with([
                    'userSettings' => fn ($q2) => $q2->where('user_id', $userId)->whereNull('deleted_at'),
                ]),
            ])
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereNull('deleted_at')
            ->whereDate('sent_at', '>=', now()->subDays(3))
            ->whereDoesntHave('source.userSettings', function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->where('status', 'disabled')
                    ->whereNull('deleted_at');
            });
    }

    public function today(int $userId, string $mode = 'updates', string $timestampField = 'sent_at', ?string $sourceType = null): Builder
    {
        $query = ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with([
                'source' => fn ($q) => $q->withEngagementCounts($userId)->with([
                    'userSettings' => fn ($q2) => $q2->where('user_id', $userId)->whereNull('deleted_at'),
                ]),
            ])
            ->where('user_id', $userId)
            ->whereDate($timestampField, now()->toDateString())
            ->whereNull('deleted_at');

        // Apply mode filters
        if ($mode === 'updates' || $mode === 'unread') {
            $query->whereNull('saved_at')
                ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                });
        }
        if ($mode === 'saved') {
            $query->whereNotNull('saved_at');
        }
        if ($mode === 'recently-read') {
            $query->whereNotNull('engaged_at')->where('is_archived', '!=', 0);
        }

        if ($sourceType && $sourceType !== 'all') {
            $query->where('source_type', $sourceType);
        }

        return $query->orderBy($timestampField, 'desc');
    }

    public function older(int $userId, string $mode = 'updates', string $timestampField = 'sent_at', ?string $sourceType = null): Builder
    {
        $query = ExtractedEmail::query()
            ->select([
                'id',
                'public_id',
                'user_id',
                'source_id',
                'sender_name',
                'sender_email',
                'subject',
                'sent_at',
                'read_at',
                'engaged_at',
                'saved_at',
                'deleted_at',
                'original_url',
            ])
            ->with([
                'source' => fn ($q) => $q->withEngagementCounts($userId)->with([
                    'userSettings' => fn ($q2) => $q2->where('user_id', $userId)->whereNull('deleted_at'),
                ]),
            ])
            ->where('user_id', $userId)
            ->whereDate($timestampField, '<', now()->toDateString())
            ->whereNull('deleted_at');

        // Apply mode filters
        if ($mode === 'updates' || $mode === 'unread') {
            $query->whereNull('saved_at')
                ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                });
        }

        if ($mode === 'saved') {
            $query->whereNotNull('saved_at');
        }
        if ($mode === 'recently-read') {
            $query->whereNotNull('engaged_at')->where('is_archived', '!=', 0);
        }

        if ($sourceType && $sourceType !== 'all') {
            $query->where('source_type', $sourceType);
        }

        return $query->orderBy($timestampField, 'desc');
    }
}
