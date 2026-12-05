<?php

namespace App\Services;

use App\Events\Cache\UpdatesDeleted;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BulkActionService
{
    use WithAuthorizationChecks;

    protected UpdateService $updateService;

    /**
     * Maximum number of items that can be processed synchronously.
     */
    private const MAX_BULK_ITEMS = 1000;

    /**
     * Threshold for transitioning to async processing (Queueing).
     */
    private const QUEUE_THRESHOLD = 5000;

    /**
     * Type → handler method mapping
     */
    private array $handlers = [
        'updates' => 'deleteEmails',
        'saved' => 'deleteEmails',
        'recently-read' => 'deleteEmails',
        'trash' => 'deleteEmails',
        'source_updates' => 'deleteEmails',
        'sources' => 'deleteEmails',
    ];

    public function __construct(UpdateService $updateService)
    {
        $this->updateService = $updateService;
    }

    /**
     * Process the bulk action.
     */
    public function process(string $type, string $action, array $ids = [], string $mode = 'partial', array $filters = []): array
    {
        $this->ensureUserIsAuthenticated();

        if ($mode === 'global') {
            $excludedIds = $filters['excluded_ids'] ?? [];

            return DB::transaction(function () use ($type, $filters, $excludedIds) {
                return $this->processGlobalAction($type, 'delete', $filters, $excludedIds);
            });
        }

        // 1. Bulk Limit Protection
        if (count($ids) > self::MAX_BULK_ITEMS) {
            Log::warning('bulk_action.limit_exceeded', [
                'user_id' => Auth::id(),
                'action' => $action,
                'count' => count($ids),
                'limit' => self::MAX_BULK_ITEMS,
                'ip' => request()->ip(),
            ]);

            return [
                'success' => 0,
                'failed' => count($ids),
                'total' => count($ids),
                'errors' => ['Maximum of '.self::MAX_BULK_ITEMS.' items can be processed at once.'],
            ];
        }

        if (empty($ids)) {
            return [
                'success' => 0,
                'failed' => 0,
                'total' => 0,
                'errors' => ['No items selected'],
            ];
        }

        if (! isset($this->handlers[$type])) {
            Log::error('Undefined bulk handler called', [
                'user_id' => Auth::id(),
                'action' => $action,
                'email_ids' => $ids,
                'ip' => request()->ip(),
                'type' => $type,
            ]);

            return [
                'success' => 0,
                'failed' => count($ids),
                'total' => count($ids),
                'errors' => ["No handler defined for type: {$type}"],
            ];
        }

        $method = $this->handlers[$type];

        // 2. Transaction Safety
        return DB::transaction(function () use ($method, $type, $ids) {
            return $this->{$method}($ids, $type);
        });
    }

    /**
     * Process global action using query-based updates for performance.
     */
    private function processGlobalAction(string $type, string $action, array $filters, array $excludedIds = []): array
    {
        $user = Auth::user();
        $query = $user->extractedEmails();

        if (! empty($excludedIds)) {
            $query->whereNotIn('id', $excludedIds);
        }

        // Apply filters safely
        if (isset($filters['unread_only']) && $filters['unread_only']) {
            $query->whereNull('read_at');
        }

        if (isset($filters['source_id'])) {
            $query->where('source_id', $filters['source_id']);
        }

        if ($type === 'saved') {
            $query->whereNotNull('saved_at');
        }

        if ($type === 'recently-read') {
            $query->whereNotNull('read_at');
        }

        if ($type === 'trash') {
            $query->withTrashed()->whereNotNull('deleted_at');
        }

        // Performance: Query-based update/delete
        $count = 0;
        if ($action === 'delete') {
            if ($type === 'trash') {
                $count = $query->forceDelete();
            } else {
                $count = $query->update(['deleted_at' => now()]);
            }
        }

        if ($count > 0) {
            UpdatesDeleted::dispatch($user->id);
        }

        Log::info('bulk_action.executed', [
            'user_id' => $user->id,
            'action' => $action,
            'entity' => $type,
            'mode' => 'global',
            'affected_count' => $count,
            'excluded_count' => count($excludedIds),
            'filters' => $filters,
            'ip' => request()->ip(),
        ]);

        return [
            'success' => $count,
            'failed' => 0,
            'total' => $count,
            'mode' => 'global',
        ];
    }

    /**
     * Unified email deletion method with User Scoping.
     */
    private function deleteEmails(array $ids, string $type): array
    {
        $user = Auth::user();

        // 1. Verify valid IDs belonging to this user in a single query
        $validIds = $user->extractedEmails()
            ->whereIn('id', $ids)
            ->pluck('id')
            ->toArray();

        // Log unauthorized access attempts
        $unauthorizedIds = array_diff($ids, $validIds);
        if (! empty($unauthorizedIds)) {
            Log::warning('Bulk action: unauthorized IDs filtered', [
                'user_id' => $user->id,
                'unauthorized_ids' => $unauthorizedIds,
                'type' => $type,
                'ip' => request()->ip(),
            ]);
        }

        if (empty($validIds)) {
            return [
                'success' => 0,
                'failed' => count($ids),
                'total' => count($ids),
                'success_ids' => [],
            ];
        }

        // 2. Bulk update in a single query
        if ($type === 'trash') {
            $count = $user->extractedEmails()
                ->whereIn('id', $validIds)
                ->forceDelete();
        } else {
            $count = $user->extractedEmails()
                ->whereIn('id', $validIds)
                ->delete();
        }

        if ($count > 0) {
            UpdatesDeleted::dispatch($user->id);
        }

        return [
            'success' => $count,
            'failed' => count($unauthorizedIds),
            'total' => count($ids),
            'success_ids' => $validIds,
        ];
    }
}
