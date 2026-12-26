<?php

namespace App\Services;

use App\Enums\SourceType;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Models\ExtractedEmail;
use App\Models\PulseEvent;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RssDeleteService
{
    public function __construct(
        private SourceService $sourceService
    ) {}

    /**
     * Perform 'Safe Detach' for an RSS source.
     * Removes user-specific messages and subscription settings.
     */
    public function delete(User $user, int $sourceId): bool
    {
        try {
            $source = Source::findOrFail($sourceId);

            if ($source->source_type !== SourceType::Rss) {
                Log::warning('Unauthorized deletion attempt on non-RSS source', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                    'type' => $source->source_type,
                ]);

                return false;
            }

            $emailCount = 0;

            DB::transaction(function () use ($user, $sourceId, &$emailCount) {
                // 1. Delete user's messages for this source
                $emailCount = ExtractedEmail::where('user_id', $user->id)
                    ->where('source_id', $sourceId)
                    ->forceDelete();

                Log::debug('[RssDeleteService] Deleted user messages', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                    'count' => $emailCount,
                ]);

                // 2. Delete user's settings for this source (unsubscribing)
                $settingsDeleted = UserSourceSetting::where('user_id', $user->id)
                    ->where('source_id', $sourceId)
                    ->forceDelete();

                Log::debug('[RssDeleteService] Deleted user source settings', [
                    'user_id' => $user->id,
                    'source_id' => $sourceId,
                    'count' => $settingsDeleted,
                ]);

                // 3. Dismiss any active Pulse notices for this source
                PulseEvent::where('user_id', $user->id)
                    ->where('source_id', $sourceId)
                    ->update(['status' => 'dismissed']);
            });

            // 3. Clear application-level caches
            $this->sourceService->clearUserSourcesCache($user->id);
            $this->sourceService->clearSourceSpecificCache($user->id, $sourceId);

            SourcesChanged::dispatch($user->id);
            if ($emailCount > 0) {
                UpdatesDeleted::dispatch($user->id);
            }

            Log::info('RSS Source detached successfully', [
                'user_id' => $user->id,
                'source_id' => $sourceId,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to detach RSS source', [
                'user_id' => $user->id,
                'source_id' => $sourceId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
