<?php

namespace App\Services\Pulse;

use App\Cache\PulseDatasetCache;
use App\Cache\PulseInsightsCache;
use App\Models\User;
use App\Services\Pulse\Contracts\InsightProvider;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use Illuminate\Support\Collection;

class PulseEngine
{
    /** @var array<InsightProvider> */
    protected array $providers;

    public function __construct()
    {
        $this->providers = collect(config('pulse.providers', []))
            ->map(fn ($provider) => app($provider))
            ->toArray();
    }

    /**
     * Run all registered providers and return the best eligible insights.
     * Results are cached for 90 seconds per user.
     *
     * @return Collection<Insight>
     */
    public function run(User $user, PulseDataset $dataset): Collection
    {
        return PulseInsightsCache::remember(
            $user->id,
            fn () => $this->calculateTopInsights($user, $dataset)
        );
    }

    /**
     * Clear the pulse cache for a specific user.
     */
    public function forget(User $user): void
    {
        PulseDatasetCache::invalidate($user->id);
        PulseInsightsCache::invalidate($user->id);
    }

    protected function calculateTopInsights(User $user, PulseDataset $dataset): \Illuminate\Support\Collection
    {
        return collect($this->providers)
            ->flatMap(function (InsightProvider $provider) use ($user, $dataset) {
                try {
                    $result = $provider->evaluate($user, $dataset);

                    return is_iterable($result) ? $result : [$result];
                } catch (\Throwable $e) {
                    report($e); // 🛡️ Signal Engine: Report but don't crash feed

                    return [];
                }
            })
            ->filter()
          // 🛡️ [v3.8] Conflict Resolution: Only one insight per source, priority to highest score.
            ->groupBy(fn (Insight $insight) => $insight->sourceId ?: 'global-'.uniqid())
            ->map(fn (Collection $group) => $group->sortByDesc(fn (Insight $i) => $i->score)->first())
            ->values()
          // 🛡️ All filtering and ranking now happen in-memory using the provided dataset.
            ->filter(fn (Insight $insight) => $this->cooldownAllowed($insight, $dataset))
            ->map(function (Insight $insight) {
                // Ranking Stabilization: score + random_int(0, 10)
                // Re-hydrating with v2.8 Signal Engine standards
                return new Insight(
                    key: $insight->key,
                    score: $insight->score + random_int(0, 10),
                    title: $insight->title,
                    description_key: $insight->description_key,
                    rationale_key: $insight->rationale_key,
                    description_meta: $insight->description_meta,
                    rationale_meta: $insight->rationale_meta,
                    rationale_type: $insight->rationale_type,
                    subjectType: $insight->subjectType,
                    hasSource: $insight->hasSource,
                    sourceName: $insight->sourceName,
                    prefix: $insight->prefix,
                    icon: $insight->icon,
                    highlight: $insight->highlight,
                    actions: $insight->actions,
                    sourceId: $insight->sourceId,
                    payload: $insight->payload
                );
            })
            ->sortByDesc(fn (Insight $insight) => $insight->score)
            ->take(3); // 🛰️ Return Top 3 prioritized insights
    }

    /**
     * Check if the given insight is allowed to be shown based on cooldown rules.
     * Uses O(1) in-memory lookup via the PulseDataset.
     */
    protected function cooldownAllowed(Insight $insight, PulseDataset $dataset): bool
    {
        $isDebug = (bool) config('pulse.debug');

        // 🛡️ [Debug Mode] Bypasses all cooldowns ONLY for debug_ keys when PULSE_DEBUG is on
        if ($isDebug && str_starts_with($insight->key, 'debug_')) {
            return true;
        }

        // 🛡️ [v3.3 DISMISS PERSISTENCE]
        // Silenced for 48h if manually dismissed (v3.5 Final logic)
        if ($dataset->wasDismissedRecently($insight->key, $insight->sourceId)) {
            return false;
        }

        // 🛡️ [v3.6] Cooldown Enforcement
        $cooldowns = config('pulse.cooldowns', []);
        $cooldownHours = $cooldowns[$insight->key] ?? $cooldowns['default'] ?? 24;
        $sourceCooldownHours = 48; // Prevent same source from spamming insights too frequently

        // 1. Check specific insight cooldown
        if ($dataset->wasShownRecently($insight->key, $insight->sourceId, $cooldownHours * 60)) {
            return false;
        }

        // 2. Check general source cooldown (protection against same-source noise)
        if ($insight->hasSource && $insight->sourceId) {
            if ($dataset->wasShownRecently('source_global', $insight->sourceId, $sourceCooldownHours * 60)) {
                return false;
            }
        }

        return true;
    }
}
