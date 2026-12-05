<?php

namespace App\Services\Search;

use App\Models\Source;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class SourceSearchService extends BaseSearchService
{
    protected function getSearchableModel(): string
    {
        return Source::class;
    }

    protected function applyUserScopes($query, int $userId)
    {
        $query->whereHas('userSettings', function ($q) use ($userId) {
            $q->where('user_id', $userId)
                ->whereNull('deleted_at');
        })->withLastEmailSent($userId);
    }

    protected function formatResults($paginator, int $userId): LengthAwarePaginator
    {
        $paginator->getCollection()->load([
            'userSettings' => function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->whereNull('deleted_at')
                    ->select('id', 'source_id', 'user_id', 'status', 'custom_domain', 'custom_name', 'created_at', 'watchlist_type');
            },
        ]);

        // User settings mapping
        $paginator->getCollection()->transform(function ($source) {
            $userSetting = $source->userSettings->first();
            $source->is_disabled = $userSetting ? $userSetting->status === 'disabled' : false;
            $source->is_favorite = $userSetting ? (bool) $userSetting->is_favorite : false;
            $source->source_name = $userSetting && $userSetting->custom_name
              ? $userSetting->custom_name
              : $source->source_name;

            $source->display_domain = $userSetting?->custom_domain ?? $source->primary_domain ?? 'No domain';

            $source->total_emails_count = $source->total_emails_count ?? 0;
            $source->read_emails_count = $source->read_emails_count ?? 0;
            $source->unread_emails_count = $source->unread_emails_count ?? 0;
            $source->engaged_emails_count = $source->engaged_emails_count ?? 0;

            return $source;
        });

        return $paginator;
    }

    public function searchUserSourcesWithCounts(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20,
        ?string $status = null /* null for all, 'disabled' for only muted, 'active' for only active */
    ): LengthAwarePaginator {
        try {
            $searchResults = Source::search($search)->get();
            $sourceIds = $searchResults->pluck('id')->toArray();

            if (empty($sourceIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            $query = Source::query()
                ->select('sources.*')
                ->withEngagementCounts($userId)
                ->withLastEmailSent($userId)
                ->with([
                    'userSettings' => fn ($q) => $q
                        ->where('user_id', $userId)
                        ->whereNull('deleted_at')
                        ->select('id', 'source_id', 'user_id', 'status', 'custom_domain', 'custom_name', 'created_at', 'watchlist_type'),
                ])
                ->whereIn('sources.id', $sourceIds);

            if ($status === 'active') {
                $query->whereDoesntHave('userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                });
            } elseif ($status === 'disabled') {
                $query->whereHas('userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                });
            }

            // Preserve Typesense result ordering
            if (! empty($sourceIds)) {
                $placeholders = implode(',', array_fill(0, count($sourceIds), '?'));
                $query->orderByRaw("FIELD(sources.id, {$placeholders})", $sourceIds);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);
        } catch (\Exception $e) {
            Log::error('Typesense search error in SourceSearchService: '.$e->getMessage());

            // Fallback: empty results if typesense fails for now (or implement fallback)
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }
    }

    //  protected function fallbackSearch(
    //       string $search,
    //       int $userId,
    //       int $page = 1,
    //       int $perPage = 20,
    //       bool $showDisabled = true,
    //       array $additionalFilters = []
    //   ): LengthAwarePaginator {
    //       $query = $this->getSearchableModel()::query();

    /**
     * MySQL fallback search
     */
    // protected function fallbackSearch(
    //   string $search,
    //   int $userId,
    //   int $page = 1,
    //   int $perPage = 20,
    //   bool $showDisabled = true,
    //   array $additionalFilters = []
    // ): LengthAwarePaginator {
    //   $query = Source::query()
    //     ->select('sources.*')
    //     ->withCount([
    //       'updates as total_emails_count' => fn($q) => $q->where('user_id', $userId),
    //       'updates as read_emails_count'  => fn($q) => $q->where('user_id', $userId)->whereNotNull('read_at'),
    //       'updates as unread_emails_count' => fn($q) => $q->where('user_id', $userId)->whereNull('read_at'),
    //     ])
    //     ->with([
    //       'userSettings' => fn($q) => $q
    //         ->where('user_id', $userId)
    //         ->whereNull('deleted_at')
    //         ->select('id', 'source_id', 'user_id', 'status', 'custom_domain', 'custom_name'),
    //     ])
    //     ->where(function ($q) use ($search) {
    //       $q->where('source_name', 'LIKE', "%{$search}%")
    //         ->orWhere('primary_domain', 'LIKE', "%{$search}%");
    //     })
    //     ->whereHas('userSettings', function ($q) use ($userId) {
    //       $q->where('user_id', $userId)
    //         ->whereNull('deleted_at');
    //     });

    //   // Filter muted sources
    //   if (!$showDisabled) {
    //     $query->whereDoesntHave('userSettings', function ($q) use ($userId) {
    //       $q->where('user_id', $userId)
    //         ->where('status', 'disabled')
    //         ->whereNull('deleted_at');
    //     });
    //   }

    //   $paginator = $query->orderBy('source_name')
    //     ->paginate($perPage, ['*'], 'page', $page);

    //   return $this->formatResults($paginator, $userId);
    // }
}
