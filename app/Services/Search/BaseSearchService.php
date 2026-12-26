<?php

namespace App\Services\Search;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

abstract class BaseSearchService
{
    abstract protected function getSearchableModel(): string;

    abstract protected function applyUserScopes($query, int $userId);

    abstract protected function formatResults($paginator, int $userId): LengthAwarePaginator;

    public function search(
        string $search,
        int $userId,
        int $page = 1,
        int $perPage = 20,
        array $additionalFilters = []
    ): LengthAwarePaginator {
        try {
            // Fetch matching IDs from Typesense without hydrating models
            $keys = $this->getSearchableModel()::search($search)->take(1000)->keys();
            $resultIds = $keys instanceof Collection ? $keys->toArray() : (array) $keys;

            if (empty($resultIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            $query = $this->getSearchableModel()::query();

            $this->applyUserScopes($query, $userId);

            $query->whereIn('id', $resultIds);

            foreach ($additionalFilters as $filter) {
                $query->where(...$filter);
            }

            // Preserve Typesense result ordering
            if (! empty($resultIds)) {
                $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
                $query->orderByRaw("FIELD(id, {$placeholders})", $resultIds);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);

        } catch (\Exception $e) {
            Log::error('Typesense search error in '.class_basename($this).': '.$e->getMessage());

            // Fallback: MySQL full-text search
            return $this->fallbackSearch($search, $userId, $page, $perPage, $additionalFilters);
        }
    }

    /**
     * MySQL fallback when Typesense fails
     */
    // protected function fallbackSearch(
    //     string $search,
    //     int $userId,
    //     int $page = 1,
    //     int $perPage = 20,
    //     array $additionalFilters = []
    // ): LengthAwarePaginator {
    //     $query = $this->getSearchableModel()::query();

    //     // User-specific scopes
    //     $this->applyUserScopes($query, $userId);

    //     // MySQL full-text search
    //     $query->where(function ($q) use ($search) {
    //         $q->where('subject', 'LIKE', "%{$search}%")
    //           ->orWhere('sender_name', 'LIKE', "%{$search}%")
    //           ->orWhere('sender_email', 'LIKE', "%{$search}%");
    //     });

    //     // Additional filters
    //     foreach ($additionalFilters as $filter) {
    //         $query->where(...$filter);
    //     }

    //     $paginator = $query->orderBy('sent_at', 'desc')
    //                       ->paginate($perPage, ['*'], 'page', $page);

    //     return $this->formatResults($paginator, $userId);
    // }
}
