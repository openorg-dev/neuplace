<?php

namespace App\Services;

use App\Exceptions\GoogleAuthException;
use App\Models\Source;
use Google\Service\Gmail;
use Illuminate\Support\Facades\Log;

class GoogleService
{
    protected AuthorizationService $authService;

    public function __construct(AuthorizationService $authService)
    {
        $this->authService = $authService;
    }

    /**
     * Returns a Gmail client with a valid access token.
     */
    protected function getGmailClient(Source $source): ?Gmail
    {
        try {
            // refreshToken handles Redis/Refresh logic and configures the internal client
            $this->authService->refreshToken($source->user_id);

            return new Gmail($this->authService->getClient());
        } catch (\Exception $e) {
            Log::error("GoogleService: Failed to get valid Gmail client for user {$source->user_id}: ".$e->getMessage());

            return null;
        }
    }

    public function listMessageIds(Source $source, int $maxResults = 10): array
    {
        $gmail = $this->getGmailClient($source);
        if (! $gmail) {
            return [];
        }

        $messages = $gmail->users_messages->listUsersMessages('me', [
            'maxResults' => $maxResults,
        ]);

        return collect($messages->getMessages())->pluck('id')->toArray();
    }

    public function getMessage(Source $source, string $messageId): ?array
    {
        $gmail = $this->getGmailClient($source);
        if (! $gmail) {
            return null;
        }

        $message = $gmail->users_messages->get('me', $messageId, ['format' => 'full']);

        return [
            'id' => $message->getId(),
            'snippet' => $message->getSnippet(),
            'payload' => $message->getPayload(),
        ];
    }

    public function fetchEmails(Source $source, int $maxResults = 10): array
    {
        try {
            $ids = $this->listMessageIds($source, $maxResults);
            $emails = [];

            foreach ($ids as $id) {
                $emails[] = $this->getMessage($source, $id);
            }

            return $emails;
        } catch (GoogleAuthException $e) {
            Log::warning('Google auth error: '.$e->getMessage());

            return [];
        } catch (\Exception $e) {
            Log::error('GoogleService fetchEmails exception: '.$e->getMessage());

            return [];
        }
    }
}
