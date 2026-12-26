<?php

namespace App\Services;

use App\Enums\SourceType;
use App\Events\BusinessEmailReceived;
use App\Events\GmailInitialProcessUpdated;
use App\Events\SourceUpdated;
use App\Exceptions\GoogleAuthException;
use App\Exceptions\GoogleReconnectRequiredException;
use App\Helpers\EmailHelper;
use App\Helpers\SourceHelper;
use App\Helpers\SubjectCleaner;
use App\Jobs\ProcessSourceMetaJob;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Carbon\Carbon;
use Google\Client;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EmailExtractionService
{
    protected AuthorizationService $authService;

    protected NotificationService $notificationService;

    public function __construct(AuthorizationService $authService, NotificationService $notificationService)
    {
        $this->authService = $authService;
        $this->notificationService = $notificationService;
    }

    /**
     * Find an existing email source by name or create one, retrying on concurrent name or slug races.
     */
    private function resolveOrCreateEmailSource(string $sourceName): Source
    {
        $source = Source::where('source_type', SourceType::Email)
            ->where('source_name', $sourceName)
            ->first();

        if ($source) {
            return $source;
        }

        // Str::slug can grow a name ("@" → "at"), so keep it within the 255-character column.
        $baseSlug = rtrim(Str::substr(Str::slug($sourceName), 0, 255), '-');
        $slug = ($baseSlug !== '' && ! Source::where('slug', $baseSlug)->exists())
            ? $baseSlug
            : $this->suffixedSlug($baseSlug);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return Source::create([
                    'source_type' => SourceType::Email,
                    'source_name' => $sourceName,
                    'slug' => $slug,
                ]);
            } catch (QueryException $e) {
                if ((string) $e->getCode() !== '23000') {
                    throw $e;
                }

                // Another sync may have created this email source concurrently.
                $existing = Source::where('source_type', SourceType::Email)
                    ->where('source_name', $sourceName)
                    ->first();

                if ($existing) {
                    return $existing;
                }

                // Otherwise the slug collided with a different source; retry with a fresh suffix.
                $slug = $this->suffixedSlug($baseSlug);
            }
        }

        return Source::create([
            'source_type' => SourceType::Email,
            'source_name' => $sourceName,
            'slug' => $this->suffixedSlug($baseSlug),
        ]);
    }

    private function suffixedSlug(string $baseSlug): string
    {
        $suffix = strtolower(Str::random(6));
        // Leave room for the suffix within the 255-character column.
        $baseSlug = rtrim(Str::substr($baseSlug, 0, 248), '-');

        return $baseSlug !== '' ? "{$baseSlug}-{$suffix}" : $suffix;
    }

    /**
     * Fetch emails via Gmail client, persist them, and dispatch jobs.
     *
     * @param  string  $context  'onboarding' | 'sync'
     */
    public function extractEmailsForUser(int $userId, Carbon $start, Carbon $end, string $context = 'sync'): array
    {

        $processed = 0;
        $skipped = 0;
        $errors = [];
        $affectedSourceIds = [];
        $newSourceNames = [];

        try {
            // Gmail client
            $client = $this->getClientForUser($userId);

            $user = User::find($userId);
            if (! $user) {
                Log::error('EmailExtractionService: User not found', ['user_id' => $userId]);

                return ['success' => false, 'processed' => 0, 'skipped' => 0, 'errors' => ['User not found'], 'affected_sources' => []];
            }
            $cleanSubjects = $user->preferences['clean_subjects'] ?? false;

            $mails = $this->extractFromGmail($userId, $client, $start, $end, $context, $cleanSubjects);

            $total = count($mails);
            foreach ($mails as $index => $mail) {
                // Broadcast saving progress (optional but good for long saving processes)
                if ($context === 'onboarding' && ($index % 5 === 0 || $index === $total - 1)) {
                    $this->broadcastProgress($userId, 'extracting', 'Saving extracted emails...', $index + 1, $total);
                }

                try {

                    // 1. Skip if sender_name is empty
                    if (empty($mail['sender_name'])) {
                        $skipped++;

                        continue;
                    }

                    $sourceName = SourceHelper::sanitizeName($mail['sender_name']);

                    $source = $this->resolveOrCreateEmailSource($sourceName);

                    // 3. User-source relation (always create/find for the user)
                    $userSetting = UserSourceSetting::firstOrCreate(
                        [
                            'user_id' => $userId,
                            'source_id' => $source->id,
                        ],
                        [
                            'custom_name' => $sourceName,
                            'status' => 'active',
                        ]
                    );

                    // Skip processing if source is disabled
                    if ($userSetting->status === 'disabled') {
                        $skipped++;

                        continue;
                    }

                    // Trigger icon job if newly created or metadata is still pending
                    if ($source->wasRecentlyCreated || $source->status_meta === 'pending') {

                        ProcessSourceMetaJob::dispatch($userId, $source->id, $mail['sender_email'] ?? $mail['from'] ?? null)
                            ->onQueue('low');

                        // Queue for batch notification at the end of the sync loop
                        if ($context === 'sync' && $source->wasRecentlyCreated) {
                            $newSourceNames[] = $source->source_name;
                        }
                    }

                    // 4. ExtractedEmail record
                    // Look up withTrashed() first to avoid race conditions and null returns on soft-deleted rows.
                    $email = ExtractedEmail::withTrashed()
                        ->where('message_id', $mail['message_id'])
                        ->where('user_id', $userId)
                        ->first();

                    // 📥 Read State Integration (Phase 1.1)
                    $apiRead = ! in_array('UNREAD', $mail['labelIds'] ?? []);

                    if (! $email) {
                        try {
                            $emailAttributes = [
                                'message_id' => $mail['message_id'],
                                'source_type' => SourceType::Email,    // ENUM based
                                'status' => 'done', // ProcessMailJob is legacy, emails are instantly done
                                'user_id' => $userId,
                                'source_id' => $source->id,
                                'sender_name' => $mail['sender_name'],
                                'sender_email' => EmailHelper::sanitize($mail['sender_email'] ?? $mail['from'] ?? null),
                                'sent_at' => isset($mail['sent_at'])
                                  ? Carbon::parse($mail['sent_at'])->timezone('UTC')
                                  : now()->timezone('UTC'),
                                'subject' => $mail['subject'] ?? '(No Subject)',
                                'read_at' => $apiRead ? now() : null, // Set read_at during ingestion
                            ];

                            // Gmail bodies are never stored; they are fetched on demand when opened.
                            $emailAttributes['body'] = null;
                            $emailAttributes['raw_message'] = null;

                            $email = ExtractedEmail::create($emailAttributes);
                        } catch (QueryException $e) {
                            // Re-fetch if another process inserted it concurrently (1062 Duplicate)
                            if ($e->getCode() == 23000) {
                                $email = ExtractedEmail::withTrashed()
                                    ->where('message_id', $mail['message_id'])
                                    ->first();
                                \Log::info('Email already exists (Duplicate suppressed): '.($mail['message_id'] ?? 'unknown'));
                            } else {
                                throw $e;
                            }
                        }
                    } else {
                        // 🔄 Incremental Read State Merge logic (for existing records)
                        // Rule: Never downgrade state (unread cannot overwrite read_at)
                        // Rule: engaged_at is protected (left untouched)
                        if ($apiRead && ! $email->read_at) {
                            $email->update(['read_at' => now()]);
                        }
                    }

                    // 5. Dispatch events
                    if ($email) {
                        // Trigger Livewire event only in sync context
                        if ($context === 'sync') {
                            event(new SourceUpdated($userId, $source));

                            event(new BusinessEmailReceived(
                                emailId: $email->id,
                                sourceId: $source->id,
                                userId: $userId,
                                context: $context
                            ));

                            $affectedSourceIds[$source->id] = true;
                        }
                    } else {
                        \Log::error('Failed to retrieve or create email during extraction: '.($mail['message_id'] ?? 'unknown'));
                    }

                    $processed++;
                } catch (QueryException $e) {
                    // Catch separately to avoid dumping SQL on DB errors
                    $errors[] = 'DB Error: '.$e->getCode();
                    \Log::warning('DB Error during extraction (SQL hidden): '.$e->getCode(), [
                        'message_id' => $mail['message_id'] ?? 'unknown',
                    ]);
                } catch (\Exception $e) {
                    $errors[] = $e->getMessage();
                    \Log::warning('Failed to save/dispatch mail: '.$e->getMessage(), [
                        'message_id' => $mail['message_id'] ?? 'unknown',
                        'sender_name' => $mail['sender_name'] ?? 'unknown',
                    ]);
                }
            }

            // Loop finished; send batch notification if new sources were discovered
            if (! empty($newSourceNames)) {
                // Deduplicate names across multiple emails from the same source
                $uniqueNewSources = array_values(array_unique($newSourceNames));
                $count = count($uniqueNewSources);

                $message = $count === 1
                  ? 'New source discovered: '.$uniqueNewSources[0]
                  : "{$count} new sources discovered: ".implode(', ', $uniqueNewSources);

                // moved to pulse feed system
                // $this->notificationService->notify(
                //   userId: $userId,
                //   type: 'source.discovered',
                //   message: $message,
                //   meta: ['source_count' => $count, 'sources' => $uniqueNewSources],
                //   dedupKey: "source.discovered.{$userId}." . md5(implode(',', $uniqueNewSources)),
                //   actionText: 'View',
                //   actionUrl: 'discoveries.index',
                //   displayMode: 'notice'
                // );
            }

            return [
                'success' => true,
                'processed' => $processed,
                'skipped' => $skipped,
                'errors' => $errors,
                'affected_sources' => array_keys($affectedSourceIds),
            ];
        } catch (GoogleReconnectRequiredException $e) {
            throw $e;
        } catch (\Exception $e) {

            Log::error("Email extraction failed for user {$userId}: ".$e->getMessage());

            return [
                'success' => false,
                'processed' => 0,
                'skipped' => 0,
                'errors' => [$e->getMessage()],
                'affected_sources' => [],
            ];
        }
    }

    public function getClientForUser(int $userId): Client
    {
        $token = $this->authService->refreshToken($userId);

        return $this->authService->getClient();
    }

    // public function getClientForUser(int $userId): \Google\Client
    // {
    //   $token  = $this->authService->refreshToken($userId);
    //   $client = $this->authService->getClient();

    //   $client->setAccessToken([
    //     'access_token'  => $token->access_token,
    //     'refresh_token' => $token->refresh_token,
    //     'expires_at'    => $token->expires_at?->timestamp,
    //   ]);

    //   return $client;
    // }

    protected function extractFromGmail(int $userId, Client $client, Carbon $start, Carbon $end, string $context = 'sync', bool $cleanSubjects = false): array
    {
        $service = new Gmail($client);

        $integration = Integration::where('user_id', $userId)->where('provider', 'gmail')->first();
        $settings = $integration?->settings['categories'] ?? config('integrations.gmail.categories');

        $categories = [];
        if (! empty($settings['promotions'])) {
            $categories[] = 'CATEGORY_PROMOTIONS';
        }
        if (! empty($settings['updates'])) {
            $categories[] = 'CATEGORY_UPDATES';
        }
        if (! empty($settings['social'])) {
            $categories[] = 'CATEGORY_SOCIAL';
        }

        // Fallback just in case nothing is selected
        if (empty($categories)) {
            return [];
        }
        $allMessages = [];

        $start = $start->copy()->timezone('UTC');
        $end = $end->copy()->timezone('UTC');

        foreach ($categories as $category) {
            $nextPageToken = null;
            $pageCount = 0;
            $maxPages = 5;
            do {
                $pageCount++;
                if ($pageCount > $maxPages) {
                    Log::warning("Gmail extraction pagination limit reached for user {$userId}.");
                    break;
                }

                $optParams = [
                    'labelIds' => [$category],
                    // 'q'          => sprintf("after:%s before:%s", $start->format('Y/m/d'), $end->format('Y/m/d')),
                    'q' => sprintf('after:%d before:%d', $start->timestamp, $end->timestamp),
                    'maxResults' => 200,
                ];
                if ($nextPageToken) {
                    $optParams['pageToken'] = $nextPageToken;
                }

                $response = null;
                $retryCount = 0;
                $maxRetries = 3;
                while ($retryCount < $maxRetries) {
                    try {
                        $response = $service->users_messages->listUsersMessages('me', $optParams);
                        break;
                    } catch (\Google\Service\Exception $e) {
                        if ($e->getCode() == 429 || $e->getCode() == 503) {
                            $retryCount++;
                            Log::warning("Gmail API rate limit/unavailable error (code {$e->getCode()}) for user {$userId}. Retry {$retryCount}/{$maxRetries}");
                            if ($retryCount >= $maxRetries) {
                                throw $e;
                            }
                            sleep(2 ** $retryCount); // exponential backoff
                        } else {
                            throw $e;
                        }
                    }
                }

                $messages = $response->getMessages() ?? [];
                $allMessages = array_merge($allMessages, $messages);

                $nextPageToken = $response->getNextPageToken();

                // Broadcast fetching progress
                if ($context === 'onboarding') {
                    $this->broadcastProgress($userId, 'extracting', 'Scanning your inbox... Found '.count($allMessages).' messages', 0, count($allMessages));
                }
            } while ($nextPageToken);
        }

        $emails = [];
        foreach ($allMessages as $message) {
            $msgId = $message->getId();
            $fullMessage = null;

            $retryCount = 0;
            $maxRetries = 3;
            while ($retryCount < $maxRetries) {
                try {
                    $fullMessage = $service->users_messages->get('me', $msgId, ['format' => 'full']);
                    break;
                } catch (\Google\Service\Exception $e) {
                    if ($e->getCode() == 429 || $e->getCode() == 503) {
                        $retryCount++;
                        Log::warning("Gmail API rate limit/unavailable on getMessage (code {$e->getCode()}) for user {$userId}. Retry {$retryCount}/{$maxRetries}");
                        if ($retryCount >= $maxRetries) {
                            throw $e;
                        }
                        sleep(2 ** $retryCount); // exponential backoff
                    } else {
                        throw $e;
                    }
                }
            }

            $headers = collect($fullMessage->getPayload()->getHeaders());

            $from = $headers->firstWhere('name', 'From')?->getValue();
            $subject = $headers->firstWhere('name', 'Subject')?->getValue();

            if ($cleanSubjects && $subject) {
                // Reply/forward prefixes and decorative leading/trailing emoji
                $subject = SubjectCleaner::clean($subject);
            }
            $dateHeader = $headers->firstWhere('name', 'Date')?->getValue();

            [$senderName, $senderEmail] = $this->parseEmailAddress($from);

            $sentAt = $dateHeader ? Carbon::parse(preg_replace('/\s*\(.*?\)\s*/', '', $dateHeader)) : null;

            $emails[] = [
                'message_id' => 'gmail:'.$msgId,
                'labelIds' => $fullMessage->getLabelIds() ?? [],
                'sender_name' => $senderName,
                'sender_email' => $senderEmail,
                'sent_at' => $sentAt,
                'subject' => $subject,
                'body' => $this->extractHtmlBody($fullMessage),
            ];

            // Broadcast per-message fetching progress
            if ($context === 'onboarding') {
                $current = count($emails);
                $total = count($allMessages);
                if ($current % 10 === 0 || $current === $total) {
                    $this->broadcastProgress($userId, 'extracting', 'Downloading message details...', $current, $total);
                }
            }
        }

        return $emails;
    }

    protected function parseEmailAddress(?string $rawFrom): array
    {
        if (! $rawFrom) {
            return [null, null];
        }

        // Gmail API already returns decoded UTF-8 headers; applying mb_decode_mimeheader
        // to decoded UTF-8 corrupts non-ASCII bytes into '?'. Only decode encoded-words (=?...?=).
        if (str_contains($rawFrom, '=?')) {
            $rawFrom = mb_decode_mimeheader($rawFrom);
        }

        if (preg_match('/^(.*)<(.+)>$/', $rawFrom, $matches)) {
            return [trim($matches[1], " \t\n\r\0\x0B\"'"), trim($matches[2])];
        }

        return [null, trim($rawFrom)];
    }

    protected function extractHtmlBody(Message $message): ?string
    {
        $payload = $message->getPayload();
        $parts = $payload->getParts();

        if (! $parts) {
            $body = $payload->getBody();

            return $body?->getData() ? base64_decode(strtr($body->getData(), '-_', '+/')) : null;
        }

        // Prefer text/html
        $html = $this->findPartWithMimeType($parts, 'text/html');
        if ($html) {
            return $html;
        }

        // Fallback to text/plain
        $plain = $this->findPartWithMimeType($parts, 'text/plain');
        if ($plain) {
            return $plain;
        }

        return null;
    }

    /**
     * Fetches the email body directly from Gmail API on-demand (bodies are never stored).
     */
    public function fetchEmailBodyOnDemand(int $userId, string $messageId): ?string
    {
        $startTime = microtime(true);
        \Log::info("[On-demand fetch] 📡 API Fetch STARTED for message: {$messageId}");

        try {
            $client = $this->getClientForUser($userId);
            $service = new Gmail($client);

            // Strip 'gmail:' prefix if present
            if (str_starts_with($messageId, 'gmail:')) {
                $messageId = substr($messageId, 6);
            }

            $fullMessage = $service->users_messages->get('me', $messageId, ['format' => 'full']);
            $body = $this->extractHtmlBody($fullMessage);

            $duration = round((microtime(true) - $startTime) * 1000, 2);
            \Log::info("[On-demand fetch] ✅ API Fetch COMPLETED in {$duration}ms for message: {$messageId}");

            return $body;
        } catch (GoogleReconnectRequiredException|GoogleAuthException $e) {
            $duration = round((microtime(true) - $startTime) * 1000, 2);
            \Log::error("[On-demand fetch] ❌ API Fetch FAILED after {$duration}ms for message {$messageId}: ".$e->getMessage());

            throw $e;
        } catch (\Exception $e) {
            $duration = round((microtime(true) - $startTime) * 1000, 2);
            \Log::error("[On-demand fetch] ❌ API Fetch FAILED after {$duration}ms for message {$messageId}: ".$e->getMessage());

            return null;
        }
    }

    protected function findPartWithMimeType(array $parts, string $mimeType): ?string
    {
        foreach ($parts as $part) {
            if ($part->getMimeType() === $mimeType) {
                return base64_decode(strtr($part->getBody()->getData(), '-_', '+/'));
            }

            if ($part->getParts()) {
                $result = $this->findPartWithMimeType($part->getParts(), $mimeType);
                if ($result) {
                    return $result;
                }
            }
        }

        return null;
    }

    protected function broadcastProgress(int $userId, string $status, string $message, int $progress, int $total)
    {
        try {
            broadcast(new GmailInitialProcessUpdated($userId, $status, $message, $progress, $total));
        } catch (\Exception $e) {
            Log::error('Failed to broadcast progress: '.$e->getMessage());
        }
    }
}
