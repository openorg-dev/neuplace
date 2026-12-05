<?php

namespace App\Services\Search;

use App\Models\ExtractedEmail;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class UpdateSearchService extends BaseSearchService
{
    protected function getSearchableModel(): string
    {
        return ExtractedEmail::class;
    }

    protected function applyUserScopes($query, int $userId)
    {
        $query->where('user_id', $userId)
            ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->where('status', 'disabled')
                    ->whereNull('deleted_at');
            });
    }

    protected function formatResults($paginator, int $userId): LengthAwarePaginator
    {
        $paginator->getCollection()->load([
            'source:id,source_name,primary_domain',
        ]);

        return $paginator;
    }

    public function searchUserUpdates(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20,
        bool $unreadOnly = false
    ): LengthAwarePaginator {
        try {
            // Typesense search
            $searchResults = ExtractedEmail::search($search)->get();
            $emailIds = $searchResults->pluck('id')->toArray();

            if (empty($emailIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            $query = ExtractedEmail::query()
                ->select([
                    'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                    'sender_email', 'subject', 'sent_at', 'read_at',
                    'engaged_at', 'saved_at', 'deleted_at', 'original_url',
                ])
                ->with([
                    'source:id,source_name,primary_domain',
                ])
                ->whereIn('extracted_emails.id', $emailIds)
                ->where('user_id', $userId)
                ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                })
                ->when($unreadOnly, function ($query) {
                    $query->whereNull('read_at');
                });

            // Preserve Typesense result ordering
            if (! empty($emailIds)) {
                $placeholders = implode(',', array_fill(0, count($emailIds), '?'));
                $query->orderByRaw("FIELD(extracted_emails.id, {$placeholders})", $emailIds);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);
        } catch (\Exception $e) {
            Log::error('Typesense search error in UpdateSearchService: '.$e->getMessage());

            return new LengthAwarePaginator([], 0, $perPage, $page);
        }
    }

    public function searchUserRecentlyRead(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20,
        bool $unreadOnly = false
    ): LengthAwarePaginator {
        try {
            // Typesense search
            $searchResults = ExtractedEmail::search($search)->get();
            $emailIds = $searchResults->pluck('id')->toArray();

            if (empty($emailIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            $query = ExtractedEmail::query()
                ->select([
                    'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                    'sender_email', 'subject', 'sent_at', 'read_at',
                    'engaged_at', 'saved_at', 'deleted_at', 'original_url',
                ])
                ->with([
                    'source:id,source_name,primary_domain',
                ])
                ->whereIn('extracted_emails.id', $emailIds)
                ->where('user_id', $userId)
                ->whereNotNull('engaged_at')
                ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                });

            // Preserve Typesense result ordering
            if (! empty($emailIds)) {
                $placeholders = implode(',', array_fill(0, count($emailIds), '?'));
                $query->orderByRaw("FIELD(extracted_emails.id, {$placeholders})", $emailIds);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);
        } catch (\Exception $e) {
            Log::error('Typesense search error in searchUserRecentlyRead: '.$e->getMessage());

            return new LengthAwarePaginator([], 0, $perPage, $page);
        }
    }

    public function searchUserSaves(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20,
        bool $unreadOnly = false
    ): LengthAwarePaginator {
        try {
            // Typesense search
            $searchResults = ExtractedEmail::search($search)->get();
            $emailIds = $searchResults->pluck('id')->toArray();

            if (empty($emailIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            $query = ExtractedEmail::query()
                ->select([
                    'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                    'sender_email', 'subject', 'sent_at', 'read_at',
                    'engaged_at', 'saved_at', 'deleted_at', 'original_url',
                ])
                ->with([
                    'source:id,source_name,primary_domain',
                ])
                ->whereIn('extracted_emails.id', $emailIds)
                ->where('user_id', $userId)
                ->whereNotNull('saved_at')
                ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                });

            // Preserve Typesense result ordering
            if (! empty($emailIds)) {
                $placeholders = implode(',', array_fill(0, count($emailIds), '?'));
                $query->orderByRaw("FIELD(extracted_emails.id, {$placeholders})", $emailIds);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);
        } catch (\Exception $e) {
            Log::error('Typesense search error in searchUserSaves: '.$e->getMessage());

            return new LengthAwarePaginator([], 0, $perPage, $page);
        }
    }

    public function searchSourceUpdates(
        int $userId,
        int $sourceId,
        string $search,
        int $page = 1,
        int $perPage = 20,
        bool $unreadOnly = false
    ): LengthAwarePaginator {
        try {
            // 1. Typesense search
            $searchResults = ExtractedEmail::search($search)->get();
            $emailIds = $searchResults->pluck('id')->toArray();

            if (empty($emailIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            // 2. Query
            $query = ExtractedEmail::query()
                ->select([
                    'id', 'public_id', 'user_id', 'source_id', 'sender_name',
                    'sender_email', 'subject', 'sent_at', 'read_at',
                    'engaged_at', 'saved_at', 'deleted_at', 'original_url',
                ])
                ->with([
                    'source:id,source_name,primary_domain',
                ])
                ->whereIn('extracted_emails.id', $emailIds)
                ->where('user_id', $userId)
                ->where('source_id', $sourceId)
                ->whereDoesntHave('source.userSettings', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->where('status', 'disabled')
                        ->whereNull('deleted_at');
                })
                ->when($unreadOnly, function ($q) {
                    $q->whereNull('read_at');
                });

            // Preserve Typesense result ordering
            if (! empty($emailIds)) {
                $placeholders = implode(',', array_fill(0, count($emailIds), '?'));
                $query->orderByRaw("FIELD(extracted_emails.id, {$placeholders})", $emailIds);
            }

            // 4. Pagination
            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);
        } catch (\Exception $e) {
            Log::error('Typesense search error in searchSourceUpdates: '.$e->getMessage());

            return new LengthAwarePaginator([], 0, $perPage, $page);
        }
    }
}
