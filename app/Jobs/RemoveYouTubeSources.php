<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SourceOrigin;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Models\ExtractedEmail;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\NotificationService;
use App\Services\SourceService;
use App\Services\SourceSpotlightService;
use App\Services\UserSourceSettingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RemoveYouTubeSources implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $userId;

    public function __construct(int $userId)
    {
        $this->userId = $userId;
        $this->onQueue(config('integrations.youtube.initialization.queue', 'high'));
    }

    public function handle(
        NotificationService $notificationService,
        SourceService $sourceService,
        UserSourceSettingService $userSourceSettingService
    ): void {
        Log::info("Starting RemoveYouTubeSources for user {$this->userId}");

        $user = User::find($this->userId);
        if (! $user) {
            Log::warning("RemoveYouTubeSources aborted: user {$this->userId} not found");

            return;
        }

        $sourceIds = UserSourceSetting::where('user_id', $this->userId)
            ->whereHas('source', function ($query) {
                $query->where('origin', SourceOrigin::YouTube);
            })
            ->pluck('source_id')
            ->all();

        // Every query is scoped to this user: the Source rows and other users'
        // settings and emails on the same channel stay untouched. Same steps as
        // SourceDeleteService::deleteSingleSource, without its policy class
        // (App\Policies\UserSourceSettingPolicy does not exist).
        $totalDeleted = 0;
        $emailsDeleted = 0;
        foreach (array_chunk($sourceIds, 100) as $chunk) {
            DB::transaction(function () use ($chunk, &$totalDeleted, &$emailsDeleted) {
                DB::table('favorites')
                    ->where('user_id', $this->userId)
                    ->whereIn('source_id', $chunk)
                    ->delete();

                $emailsDeleted += ExtractedEmail::withTrashed()
                    ->where('user_id', $this->userId)
                    ->whereIn('source_id', $chunk)
                    ->forceDelete();

                $totalDeleted += UserSourceSetting::withTrashed()
                    ->where('user_id', $this->userId)
                    ->whereIn('source_id', $chunk)
                    ->forceDelete();
            });
        }

        $sourceService->clearUserSourcesCache($this->userId);
        $userSourceSettingService->clearUserCache($this->userId, 0);
        SourceSpotlightService::clearUserCache($this->userId);

        if ($emailsDeleted > 0) {
            UpdatesDeleted::dispatch($this->userId);
        }

        if ($totalDeleted > 0) {
            SourcesChanged::dispatch($this->userId);
        }

        $notificationService->notify(
            userId: $this->userId,
            type: 'integration.youtube.sources_removed',
            message: 'YouTube channels removed',
            meta: [
                'description' => "{$totalDeleted} YouTube ".($totalDeleted === 1 ? 'channel has' : 'channels have').' been removed from your account.',
                'count' => $totalDeleted,
            ],
            dedupKey: 'youtube_sources_removed_'.$this->userId.'_'.time(),
            displayMode: 'notice',
            isDismissible: true
        );

        Log::info("RemoveYouTubeSources completed for user {$this->userId}. Total removed: {$totalDeleted}");
    }
}
