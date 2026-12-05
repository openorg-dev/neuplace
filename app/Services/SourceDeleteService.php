<?php

namespace App\Services;

use App\Models\ExtractedEmail;
use App\Models\Favorite;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Policies\UserSourceSettingPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SourceDeleteService
{
    public function __construct(
        private SourceService $sourceService
    ) {}

    /**
     * Bulk delete sources with policy validation.
     */
    public function deleteSources(User $user, array $sourceIds): array
    {
        $result = [
            'deleted' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        try {
            $policy = app(UserSourceSettingPolicy::class);
            $validation = $policy->validateBulkDelete($user, $sourceIds);

            if (empty($validation['valid_ids'])) {
                $result['failed'] = count($sourceIds);
                $result['errors'] = $validation['errors'];

                return $result;
            }

            DB::transaction(function () use ($user, $validation, &$result) {
                foreach ($validation['valid_ids'] as $sourceId) {
                    try {
                        $deleted = $this->deleteSingleSource($user, $sourceId);

                        if ($deleted) {
                            $result['deleted']++;
                        } else {
                            $result['failed']++;
                            $result['errors'][] = "Source {$sourceId} could not be deleted";
                        }
                    } catch (\Exception $e) {
                        $result['failed']++;
                        $result['errors'][] = "Source {$sourceId}: ".$e->getMessage();
                        Log::error('Failed to delete source', [
                            'user_id' => $user->id,
                            'source_id' => $sourceId,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

            if ($result['deleted'] > 0) {
                $this->sourceService->clearUserSourcesCache($user->id);

                Log::info('Bulk source deletion completed', [
                    'user_id' => $user->id,
                    'deleted_count' => $result['deleted'],
                    'failed_count' => $result['failed'],
                ]);
            }

            $result['errors'] = array_merge($result['errors'], $validation['errors']);

            return $result;

        } catch (\Exception $e) {
            Log::error('Bulk source deletion failed', [
                'user_id' => $user->id,
                'source_ids' => $sourceIds,
                'error' => $e->getMessage(),
            ]);

            $result['failed'] = count($sourceIds);
            $result['errors'][] = 'Transaction failed: '.$e->getMessage();

            return $result;
        }
    }

    /**
     * Delete a single source with policy validation.
     */
    public function deleteSingleSource(User $user, int $sourceId): bool
    {
        try {
            $policy = app(UserSourceSettingPolicy::class);
            if (! $policy->deleteSource($user, $sourceId)) {
                Log::warning('Source deletion blocked by policy', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                ]);

                return false;
            }

            DB::transaction(function () use ($user, $sourceId) {
                // 1. Remove from favorites
                $favoritesDeleted = DB::table('favorites')
                    ->where('user_id', $user->id)
                    ->where('source_id', $sourceId)
                    ->delete();

                // 2. Delete emails (cascades to RecentlyRead and Reminders)
                $emailsDeleted = ExtractedEmail::where('source_id', $sourceId)
                    ->where('user_id', $user->id)
                    ->forceDelete();

                // 3. Hard-delete UserSourceSetting
                $settingDeleted = UserSourceSetting::where('user_id', $user->id)
                    ->where('source_id', $sourceId)
                    ->forceDelete();

                Log::debug('Source deletion details', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                    'favorites_deleted' => $favoritesDeleted,
                    'emails_deleted' => $emailsDeleted,
                    'setting_deleted' => $settingDeleted,
                ]);
            });

            // 4. Clear caches
            $this->sourceService->clearUserSourcesCache($user->id);

            Log::info('Source deleted successfully', [
                'user_id' => $user->id,
                'source_id' => $sourceId,
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to delete source', [
                'user_id' => $user->id,
                'source_id' => $sourceId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Restore deleted sources with policy validation.
     */
    public function restoreSource(User $user, int $sourceId): bool
    {
        try {
            $policy = app(UserSourceSettingPolicy::class);
            if (! $policy->restoreSource($user, $sourceId)) {
                Log::warning('Source restoration blocked by policy', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                ]);

                return false;
            }

            $restored = UserSourceSetting::withTrashed()
                ->where('user_id', $user->id)
                ->where('source_id', $sourceId)
                ->restore();

            if ($restored) {
                $this->sourceService->clearUserSourcesCache($user->id);
                Log::info('Source restored successfully', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                ]);
            }

            return (bool) $restored;

        } catch (\Exception $e) {
            Log::error('Failed to restore source', [
                'user_id' => $user->id,
                'source_id' => $sourceId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * List the user's deleted sources with policy validation.
     */
    public function getDeletedSources(User $user)
    {
        return UserSourceSetting::withTrashed()
            ->where('user_id', $user->id)
            ->whereNotNull('deleted_at')
            ->with('source')
            ->get()
            ->filter(function ($userSetting) use ($user) {
                return $user->can('view', $userSetting);
            })
            ->pluck('source');
    }

    /**
     * Pre-check before deleting a single source.
     */
    public function canDeleteSource(User $user, int $sourceId): array
    {
        $policy = app(UserSourceSettingPolicy::class);

        try {
            $canDelete = $policy->deleteSource($user, $sourceId);

            if ($canDelete) {
                // Additional info (e.g. number of emails to be deleted)
                $emailCount = ExtractedEmail::where('source_id', $sourceId)
                    ->where('user_id', $user->id)
                    ->count();

                $favoriteCount = Favorite::where('source_id', $sourceId)
                    ->where('user_id', $user->id)
                    ->count();

                return [
                    'can_delete' => true,
                    'email_count' => $emailCount,
                    'favorite_count' => $favoriteCount,
                    'message' => "This will delete {$emailCount} emails and remove from favorites",
                ];
            } else {
                return [
                    'can_delete' => false,
                    'message' => 'You are not authorized to delete this source',
                ];
            }

        } catch (\Exception $e) {
            Log::error('Source deletion pre-check failed', [
                'user_id' => $user->id,
                'source_id' => $sourceId,
                'error' => $e->getMessage(),
            ]);

            return [
                'can_delete' => false,
                'message' => 'Error checking deletion permissions',
            ];
        }
    }

    /**
     * Pre-check before bulk deleting sources.
     */
    public function canDeleteSources(User $user, array $sourceIds): array
    {
        $policy = app(UserSourceSettingPolicy::class);
        $validation = $policy->validateBulkDelete($user, $sourceIds);

        $totalEmailCount = ExtractedEmail::whereIn('source_id', $validation['valid_ids'])
            ->where('user_id', $user->id)
            ->count();

        $totalFavoriteCount = Favorite::whereIn('source_id', $validation['valid_ids'])
            ->where('user_id', $user->id)
            ->count();

        return [
            'can_delete' => ! empty($validation['valid_ids']),
            'valid_count' => count($validation['valid_ids']),
            'total_count' => count($sourceIds),
            'email_count' => $totalEmailCount,
            'favorite_count' => $totalFavoriteCount,
            'errors' => $validation['errors'],
            'message' => sprintf(
                'This will delete %d sources, %d emails and remove %d favorites',
                count($validation['valid_ids']),
                $totalEmailCount,
                $totalFavoriteCount
            ),
        ];
    }
}
