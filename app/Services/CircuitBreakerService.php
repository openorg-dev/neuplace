<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CircuitBreakerService
{
    private string $service;

    const STATE_CLOSED = 'closed';

    const STATE_OPEN = 'open';

    /** Consecutive failures before opening the circuit */
    const CONSECUTIVE_THRESHOLD = 20;

    /** Seconds the circuit stays open (30 min) */
    const OPEN_TTL_SECONDS = 1800;

    /**
     * Dead-source detection: mark a source inactive if it returns 404
     * continuously for at least 24 hours while the domain circuit is closed.
     */
    const DEAD_SOURCE_MIN_FAILING_SECONDS = 86400;

    public function __construct(string $service)
    {
        // Normalize "rss:www.youtube.com" to "rss:youtube.com"
        $this->service = preg_replace('/(^|:)www\./', '$1', $service);
    }

    public function isOpen(): bool
    {
        return Cache::get($this->stateKey()) === self::STATE_OPEN;
    }

    public function getConsecutiveFailures(): int
    {
        return (int) Cache::get($this->consecutiveKey(), 0);
    }

    /**
     * Reset the consecutive failure counter.
     * Note: does not close an open circuit; it closes automatically via TTL.
     */
    public function recordSuccess(): void
    {
        Cache::put($this->consecutiveKey(), 0, 3600);
    }

    /**
     * Increment the failure counter and open the circuit when the threshold is reached.
     */
    public function recordFailure(): void
    {
        $count = Cache::increment($this->consecutiveKey());
        // Refresh TTL on every failure (counter stays active for 1 hour)
        Cache::put($this->consecutiveKey(), $count, 3600);

        if ($count >= self::CONSECUTIVE_THRESHOLD) {
            $this->tripOpen();
        }
    }

    /**
     * Record the first 404 timestamp while the circuit is closed.
     * Returns true once continuous failures reach DEAD_SOURCE_MIN_FAILING_SECONDS (24h).
     */
    public function shouldMarkSourceDead(int $sourceId): bool
    {
        $key = $this->deadSourceKey($sourceId);
        $now = now()->timestamp;

        Cache::add($key, $now, 86400 * 7); // Keep first failure timestamp for 7 days without overwriting

        $firstFailureAt = (int) Cache::get($key, $now);

        return ($now - $firstFailureAt) >= self::DEAD_SOURCE_MIN_FAILING_SECONDS;
    }

    /**
     * Reset the dead-source timer when a source syncs successfully.
     */
    public function recordSourceSuccess(int $sourceId): void
    {
        Cache::forget($this->deadSourceKey($sourceId));
    }

    private function deadSourceKey(int $sourceId): string
    {
        return "cb:{$this->service}:source:{$sourceId}:first_dead_failure_at";
    }

    private function tripOpen(): void
    {
        $alreadyOpen = $this->isOpen();

        Cache::put($this->stateKey(), self::STATE_OPEN, self::OPEN_TTL_SECONDS);
        Cache::put($this->consecutiveKey(), 0, 3600); // Reset counter to start fresh after TTL

        if (! $alreadyOpen) {
            Log::warning("[CircuitBreaker] '{$this->service}' → OPEN", [
                'open_until' => now()->addSeconds(self::OPEN_TTL_SECONDS)->toDateTimeString(),
            ]);
        }
    }

    private function stateKey(): string
    {
        return "cb:{$this->service}:state";
    }

    private function consecutiveKey(): string
    {
        return "cb:{$this->service}:consecutive";
    }
}
