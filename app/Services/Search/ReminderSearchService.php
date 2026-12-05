<?php

namespace App\Services\Search;

use App\Models\ExtractedEmail;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class ReminderSearchService extends BaseSearchService
{
    protected function getSearchableModel(): string
    {
        return ExtractedEmail::class;
    }

    protected function applyUserScopes($query, int $userId)
    {
        $query->whereHas('reminders', function ($q) use ($userId) {
            $q->where('user_id', $userId)
                ->active();
        });
    }

    protected function formatResults($paginator, int $userId): LengthAwarePaginator
    {
        $paginator->getCollection()->load([
            'source:id,source_name,primary_domain',
            'reminders' => function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->active()
                    ->select(['id', 'user_id', 'email_id', 'remind_until', 'created_at', 'updated_at']);
            },
        ]);

        $paginator->getCollection()->transform(function ($email) {
            $reminder = $email->reminders->first();

            if ($reminder) {
                $email->reminder_created_at = $reminder->created_at;
                $email->reminder_updated_at = $reminder->updated_at;
                $email->reminder_until = $reminder->remind_until;
                $email->reminder_id = $reminder->id;
            }

            return $email;
        });

        return $paginator;
    }

    public function searchUserReminders(
        int $userId,
        string $search,
        int $page = 1,
        int $perPage = 20
    ): LengthAwarePaginator {
        try {
            $searchResults = ExtractedEmail::search($search)->get();
            $emailIds = $searchResults->pluck('id')->toArray();

            if (empty($emailIds)) {
                return new LengthAwarePaginator([], 0, $perPage, $page);
            }

            $query = ExtractedEmail::query()
                ->select([
                    'id',
                    'message_id',
                    'source_id',
                    'sender_name',
                    'sender_email',
                    'sent_at',
                    'subject',
                    'created_at',
                    'read_at',
                ])
                ->with([
                    'source:id,source_name,primary_domain',
                    'reminders' => function ($q) use ($userId) {
                        $q->where('user_id', $userId)
                            ->active()
                            ->select(['id', 'user_id', 'email_id', 'remind_until', 'created_at', 'updated_at']);
                    },
                ])
                ->whereIn('extracted_emails.id', $emailIds)
                ->whereHas('reminders', function ($q) use ($userId) {
                    $q->where('user_id', $userId)
                        ->active();
                });

            // Preserve Typesense result ordering
            if (! empty($emailIds)) {
                $placeholders = implode(',', array_fill(0, count($emailIds), '?'));
                $query->orderByRaw("FIELD(extracted_emails.id, {$placeholders})", $emailIds);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return $this->formatResults($paginator, $userId);
        } catch (\Exception $e) {
            Log::error('Typesense search error in ReminderSearchService: '.$e->getMessage());

            return $this->fallbackSearch($search, $userId, $page, $perPage);
        }
    }

    /**
     * MySQL fallback search
     */
    // protected function fallbackSearch(
    //   string $search,
    //   int $userId,
    //   int $page = 1,
    //   int $perPage = 20
    // ): LengthAwarePaginator {
    //   $query = ExtractedEmail::query()
    //     ->select([
    //       'id',
    //       'message_id',
    //       'source_id',
    //       'sender_name',
    //       'sender_email',
    //       'sent_at',
    //       'subject',
    //       'created_at',
    //       'read_at'
    //     ])
    //     ->with([
    //       'source:id,source_name,primary_domain',
    //       'reminders' => function ($q) use ($userId) {
    //         $q->where('user_id', $userId)
    //           ->active()
    //           ->select(['id', 'user_id', 'email_id', 'remind_until', 'created_at', 'updated_at']);
    //       }
    //     ])
    //     ->whereHas('reminders', function ($q) use ($userId) {
    //       $q->where('user_id', $userId)
    //         ->active();
    //     })
    //     ->where(function ($q) use ($search) {
    //       $q->where('subject', 'LIKE', "%{$search}%")
    //         ->orWhere('sender_name', 'LIKE', "%{$search}%")
    //         ->orWhere('sender_email', 'LIKE', "%{$search}%")
    //         ->orWhereHas('source', function ($sourceQuery) use ($search) {
    //           $sourceQuery->where('source_name', 'LIKE', "%{$search}%")
    //             ->orWhere('primary_domain', 'LIKE', "%{$search}%");
    //         });
    //     });

    //   $paginator = $query->orderBy('sent_at', 'desc')
    //     ->paginate($perPage, ['*'], 'page', $page);

    //   return $this->formatResults($paginator, $userId);
    // }
}
