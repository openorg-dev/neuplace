<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiConnectionProblem;
use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Models\AiConnectionCheck;
use App\Models\User;

/**
 * Tracks the health of the active AI provider connection without making network requests.
 */
class AiConnectionHealth
{
    public function __construct(
        private readonly AiSettings $aiSettings,
    ) {}

    public function activeProvider(): AiProvider
    {
        return $this->aiSettings->activeProvider();
    }

    public function status(?AiProvider $provider = null): AiConnectionStatus
    {
        if (config('services.source_classifier', 'gemini') !== 'gemini') {
            return AiConnectionStatus::Healthy;
        }

        $config = $this->aiSettings->resolve($provider);

        if (! $config->isConfigured()) {
            return AiConnectionStatus::NotConfigured;
        }

        $check = $this->matchingCheck($config);

        if ($check === null) {
            return AiConnectionStatus::Untested;
        }

        return $check->ok ? AiConnectionStatus::Healthy : AiConnectionStatus::Failed;
    }

    public function problem(?AiProvider $provider = null): ?AiConnectionProblem
    {
        if (config('services.source_classifier', 'gemini') !== 'gemini') {
            return null;
        }

        $config = $this->aiSettings->resolve($provider);

        if (! $config->isConfigured()) {
            return null;
        }

        $check = $this->matchingCheck($config);

        if ($check === null || $check->ok) {
            return null;
        }

        return $check->problem;
    }

    /**
     * Whether a connection that was set up has stopped working. Never having
     * set one up is a choice, not a problem.
     */
    public function needsAttention(): bool
    {
        return $this->status() === AiConnectionStatus::Failed
            || ($this->status() === AiConnectionStatus::NotConfigured && $this->aiSettings->resolve()->undecryptable);
    }

    public function blocksJobs(): bool
    {
        if ($this->status() !== AiConnectionStatus::Failed) {
            return false;
        }

        $problem = $this->problem();

        return $problem !== null && $problem->isRejection();
    }

    /**
     * @param  bool  $becameActive  The owner just switched to this provider, so sources that
     *                              arrived under the previous one may still be waiting.
     */
    public function record(AiProviderConfig $tested, ?AiConnectionProblem $problem, bool $becameActive = false): void
    {
        if ($problem !== null && $problem->isTemporary()) {
            return;
        }

        $current = $this->aiSettings->resolve($tested->provider);

        if (! $current->isConfigured()) {
            return;
        }

        $fingerprint = $this->fingerprint($current);

        if (! hash_equals($fingerprint, $this->fingerprint($tested))) {
            return;
        }

        $existing = AiConnectionCheck::query()
            ->where('provider', $tested->provider->value)
            ->first();

        $wasHealthy = $existing !== null
            && $existing->ok
            && hash_equals($existing->fingerprint, $fingerprint);

        $ok = $problem === null;

        AiConnectionCheck::query()->updateOrCreate(
            ['provider' => $tested->provider->value],
            [
                'fingerprint' => $fingerprint,
                'ok' => $ok,
                'problem' => $problem?->value,
                'checked_at' => now(),
            ],
        );

        if ($ok && (! $wasHealthy || $becameActive) && $tested->provider === $this->aiSettings->activeProvider()) {
            $this->dispatchBackfillForAcceptedUsers($tested->provider);
        }
    }

    public function fingerprint(AiProviderConfig $config): string
    {
        $payload = json_encode([
            $config->provider->value,
            $config->apiKey,
            $config->url,
            $config->model,
        ], JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    private function matchingCheck(AiProviderConfig $config): ?AiConnectionCheck
    {
        $check = AiConnectionCheck::query()
            ->where('provider', $config->provider->value)
            ->first();

        if ($check === null) {
            return null;
        }

        if (! hash_equals($check->fingerprint, $this->fingerprint($config))) {
            return null;
        }

        return $check;
    }

    private function dispatchBackfillForAcceptedUsers(AiProvider $provider): void
    {
        User::query()->chunkById(200, function ($users) use ($provider): void {
            foreach ($users as $user) {
                if ($user->acceptsAiProvider($provider)) {
                    BackfillSourceClassificationJob::dispatch($user->id)->onQueue('low');
                }
            }
        });
    }
}
