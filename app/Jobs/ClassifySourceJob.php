<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiProvider;
use App\Events\Cache\SourcesChanged;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Assigns a topic and kind from the closed taxonomy to a source.
 *
 * Sources are shared across users while opt-in is per-user, so this job carries
 * both IDs: the result is written to the shared source, while the triggering
 * user's opt-in determines whether the AI call may run.
 */
class ClassifySourceJob implements ShouldBeUnique, ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public bool $failOnTimeout = true;

    /**
     * Self-expiring uniqueness lock: a lock without a TTL would permanently silence
     * a source if a job is lost. Set well above worst-case execution time.
     */
    public int $uniqueFor = 21600;

    public int $timeout = 60;

    public function __construct(
        public readonly int $sourceId,
        public readonly int $triggeredByUserId,
        public readonly bool $force = false,
    ) {}

    /**
     * One job per source at a time, since multiple subscribers of a shared source may dispatch it.
     */
    public function uniqueId(): string
    {
        return 'classify-source-'.$this->sourceId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new Middleware\AiRateLimitMiddleware];
    }

    public function handle(
        SourceClassifier $classifier,
        NewsletterPlatformPage $platformPage,
        AiSettings $aiSettings,
        ?AiConnectionHealth $health = null,
    ): void {
        $health ??= app(AiConnectionHealth::class);

        if ($this->batch()?->cancelled()) {
            return;
        }

        $source = Source::find($this->sourceId);

        if (! $source) {
            return;
        }

        // Resolve settings once so the consent check and the request use the exact same provider.
        $config = $aiSettings->resolve();

        // Opt-in and provider consent are checked at runtime so disabling or switching providers while queued prevents the AI call.
        if (! $this->triggeringUserAcceptsProvider($config->provider)) {
            Log::info('Classification skipped: opt-in withdrawn or provider not accepted', [
                'source_id' => $this->sourceId,
                'user_id' => $this->triggeredByUserId,
                'provider' => $config->provider->value,
            ]);

            return;
        }

        if (! $this->force && $this->alreadyClassified($source)) {
            return;
        }

        if (config('services.source_classifier', 'gemini') === 'gemini' && ! $config->isConfigured()) {
            Log::info('Classification skipped: AI is not configured', [
                'source_id' => $this->sourceId,
                'provider' => $config->provider->value,
            ]);

            return;
        }

        if ($health->blocksJobs()) {
            Log::info('Classification skipped: AI connection is blocked', [
                'source_id' => $this->sourceId,
                'provider' => $config->provider->value,
            ]);

            return;
        }

        $preserveExisting = $this->force && $source->status_tagging === Source::STATUS_SUCCESS;

        // Newsletter platforms store the platform bio rather than the publication's;
        // fetch the publication's own page here only when an opted-in user runs the job.
        if ($platformPage->isPlatformDomain($source->primary_domain)) {
            $description = $this->platformDescription($platformPage);

            // If the page is unavailable, do not fall back or guess; leave unclassified.
            // Never log the username.
            if ($description === null) {
                if (! $preserveExisting) {
                    $source->update(['description' => null]);
                }

                Log::info('Classification skipped: no description on platform page', [
                    'source_id' => $source->id,
                ]);

                return;
            }

            $source->update(['description' => $description]);
        }

        if (! $preserveExisting) {
            $source->update(['status_tagging' => Source::STATUS_PROCESSING]);
        }

        $result = $classifier->classify(ClassificationInput::fromSource($source), $config);

        if ($result->isFailure()) {
            if ($result->problem?->isConnectionWide()) {
                $health->record($config, $result->problem);
            }

            if (! $preserveExisting) {
                $source->update([
                    'status_tagging' => Source::STATUS_FAILED,
                    'last_processed_tagging_at' => now(),
                ]);
            }

            $exception = new \RuntimeException("Source {$this->sourceId} could not be classified: {$result->error}");

            if ($result->problem?->isRejection()) {
                $this->fail($exception);

                return;
            }

            // Let failures bubble to the queue so they are recorded rather than silently swallowed.
            throw $exception;
        }

        if ($result->providerAnswered) {
            $health->record($config, null);
        }

        $source->update([
            'topic' => $result->topic,
            'purpose' => app(TaggingVocabulary::class)->storedPurpose($result->purpose),
            'status_tagging' => Source::STATUS_SUCCESS,
            'last_processed_tagging_at' => now(),
        ]);

        $subscriberIds = UserSourceSetting::where('source_id', $source->id)
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('user_id');

        foreach ($subscriberIds as $subscriberId) {
            SourcesChanged::dispatch((int) $subscriberId);
        }

        Log::info('Source classified', [
            'source_id' => $source->id,
            'topic' => $result->topic,
            'purpose' => $result->purpose,
            'classifier' => $classifier->identifier($config),
            'latency_ms' => $result->latencyMs,
        ]);
    }

    /**
     * Sender address is not stored on the source row; read from the opted-in user's
     * emails solely to fetch the publication page, never persisted or sent to the AI provider.
     */
    private function platformDescription(NewsletterPlatformPage $platformPage): ?string
    {
        $senderEmail = ExtractedEmail::query()
            ->where('source_id', $this->sourceId)
            ->where('user_id', $this->triggeredByUserId)
            ->whereNotNull('sender_email')
            ->latest('sent_at')
            ->value('sender_email');

        return $senderEmail ? $platformPage->fetchDescription($senderEmail) : null;
    }

    private function triggeringUserAcceptsProvider(AiProvider $provider): bool
    {
        $user = User::find($this->triggeredByUserId);

        return $user !== null && $user->acceptsAiProvider($provider);
    }

    /**
     * Skip already-classified sources to avoid label churn and redundant AI calls.
     * Check status rather than tag fields, since publications with no topic leave both null.
     */
    private function alreadyClassified(Source $source): bool
    {
        return $source->status_tagging === Source::STATUS_SUCCESS;
    }
}
