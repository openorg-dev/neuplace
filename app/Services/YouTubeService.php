<?php

namespace App\Services;

use App\Events\YouTubeImportProgress;
use Google\Service\YouTube;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class YouTubeService
{
    protected AuthorizationService $authService;

    public function __construct(AuthorizationService $authService)
    {
        $this->authService = $authService;
    }

    /**
     * Fetch all YouTube subscriptions on the fly (YouTube Data API v3, 1 unit/request,
     * max 50/page) without persisting to DB.
     */
    public function fetchSubscriptions(int $userId): Collection
    {
        try {
            $this->authService->refreshToken($userId);
        } catch (\Exception $e) {
            Log::error("YouTube fetchSubscriptions: Token refresh failed for user {$userId}: ".$e->getMessage());
            throw new \Exception('YouTube API authentication failed: '.$e->getMessage(), 0, $e);
        }

        $client = $this->authService->getClient();
        $youtube = new YouTube($client);

        $channels = collect();
        $pageToken = null;
        $hopCount = 0;
        $maxPages = 20; // Cap at ~1000 subscriptions

        do {
            $hopCount++;
            if ($hopCount > $maxPages) {
                Log::warning("YouTube: Subscription pagination limit reached for user {$userId}. Stopping at {$channels->count()} channels.");
                break;
            }
            $params = [
                'mine' => true,
                'maxResults' => 50,
            ];

            if ($pageToken) {
                $params['pageToken'] = $pageToken;
            }

            try {
                $response = $youtube->subscriptions->listSubscriptions('snippet', $params);
            } catch (\Google\Service\Exception $e) {
                Log::error("YouTube API error for user {$userId}: ".$e->getMessage());
                throw $e;
            }

            foreach ($response->getItems() as $item) {
                $snippet = $item->getSnippet();
                $resourceId = $snippet->getResourceId();

                $channels->push([
                    'channel_id' => $resourceId->getChannelId(),
                    'title' => $snippet->getTitle(),
                    'description' => $snippet->getDescription(),
                    'thumbnail_url' => $snippet->getThumbnails()?->getMedium()?->getUrl()
                                    ?? $snippet->getThumbnails()?->getDefault()?->getUrl(),
                ]);
            }

            // Broadcast fetching progress
            event(new YouTubeImportProgress($userId, 'fetching', $channels->count(), 0));

            $pageToken = $response->getNextPageToken();
        } while ($pageToken);

        Log::info("Fetched {$channels->count()} YouTube subscriptions for user {$userId}");

        return $channels;
    }
}
