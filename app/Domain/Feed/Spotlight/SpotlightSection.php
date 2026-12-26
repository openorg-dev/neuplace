<?php

namespace App\Domain\Feed\Spotlight;

use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedRef;
use App\Domain\Feed\FeedSection;
use App\Domain\Updates\BurstGrouper;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Domain\Updates\SpotlightEngine;
use App\Domain\Updates\UpdateScorer;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Spotlight on the shared feed core. A ref is one email (key = its id); meta holds the label
 * and ranking score decided at selection time, because both depend on engagement joins and
 * must not change while the list is on screen. Cards are built from the database on every
 * hydrate, so titles, timezone and read state are always current.
 *
 * Units are what the user sees: a burst of emails from one source counts as one.
 */
class SpotlightSection implements FeedSection
{
    /**
     * Sources with an active Pulse card, read during the last hydrate. A read card on such a
     * source stays in the list.
     *
     * @var array<int, int|string>|null
     */
    protected ?array $pulseSourceIds = null;

    public function __construct(
        protected SpotlightEngine $engine,
        protected UpdateScorer $scorer,
        protected BurstGrouper $burstGrouper,
    ) {}

    public function name(): string
    {
        return 'spotlight';
    }

    public function staysCaughtUp(): bool
    {
        return true;
    }

    public function onePerSource(): bool
    {
        return true;
    }

    public function limit(User $user, FeedContext $context): int
    {
        if (! $user->showsSpotlight() || $user->isLearningSources()) {
            return 0;
        }

        return $this->engine->getDynamicLimit($context->unreadCount);
    }

    public function room(User $user, array $shown, int $limit): int
    {
        $units = $this->units($this->ordered($shown, $this->hydrate($user, $shown)));

        $unread = 0;
        foreach ($units as $unit) {
            foreach ($this->unitCards($unit) as $card) {
                if (! $this->isSettled($card)) {
                    $unread++;

                    break;
                }
            }
        }

        return $limit - $unread;
    }

    public function candidates(User $user): array
    {
        $userId = $user->id;
        $pulseSourceIds = $this->engine->getActivePulseSourceIds($userId);
        $excludedIds = $this->engine->getExcludedSourceIds($userId);

        $candidates = ExtractedEmail::query()
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $userId)
            ->whereHas('source.userSettings', function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->whereNull('deleted_at');
            })
            ->whereNull('deleted_at')
            ->where('sent_at', '<=', now()->subHours(24))
            ->where('sent_at', '>=', now()->subDays(30))
            ->where(function ($q) use ($pulseSourceIds) {
                $q->whereNull('read_at')
                    ->orWhereIn('source_id', $pulseSourceIds);
            })
            ->when(! empty($excludedIds), fn ($q) => $q->whereNotIn('source_id', $excludedIds))
            ->orderBy('sent_at', 'desc')
            ->limit(100)
            ->get();

        if ($candidates->isEmpty()) {
            return [];
        }

        $userAgeDays = $this->userAgeDays($user);
        $scored = $this->score($candidates, $user, $userAgeDays);

        // Diversity rule: at most X items per source in the pool.
        $diversityLimit = config('spotlight.guardrails.diversity_max_per_source', 1);
        $pool = $scored->sortByDesc('intelligence_score')
            ->filter(fn ($item) => $this->engine->resolveLabel($item, $userAgeDays) !== null)
            ->groupBy('source_id')
            ->flatMap(fn ($sourceItems) => $sourceItems->take($diversityLimit))
            ->sortByDesc('intelligence_score');

        return $pool->map(fn ($item) => $this->refFor($item, $userAgeDays))->values()->all();
    }

    public function newCandidates(User $user, CarbonInterface $since): array
    {
        $userId = $user->id;
        $excludedIds = $this->engine->getExcludedSourceIds($userId);

        // Items that crossed the 24 h line since the list was built.
        $candidates = ExtractedEmail::query()
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $userId)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereNull('deleted_at')
            ->where('sent_at', '<=', now()->subHours(24))
            ->where('sent_at', '>', $since->copy()->subHours(24))
            ->where('sent_at', '>=', now()->subDays(30))
            ->when(! empty($excludedIds), fn ($q) => $q->whereNotIn('source_id', $excludedIds))
            ->orderBy('sent_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get();

        if ($candidates->isEmpty()) {
            return [];
        }

        $userAgeDays = $this->userAgeDays($user);
        $refs = [];
        foreach ($this->score($candidates, $user, $userAgeDays) as $item) {
            if ($this->engine->resolveLabel($item, $userAgeDays) !== null) {
                $refs[] = $this->refFor($item, $userAgeDays);
            }
        }

        return $refs;
    }

    public function hydrate(User $user, array $refs, ?string $sourceType = null): array
    {
        $this->pulseSourceIds = $this->engine->getActivePulseSourceIds($user->id);

        if ($refs === []) {
            return [];
        }

        $excludedIds = $this->engine->getExcludedSourceIds($user->id);

        $emails = ExtractedEmail::query()
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $user->id)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $user->id)
            ->whereIn('id', array_map(fn (FeedRef $ref) => (int) $ref->key, $refs))
            ->when(! empty($excludedIds), fn ($q) => $q->whereNotIn('source_id', $excludedIds))
            ->get()
            ->keyBy('id');

        $tz = $user->timezone ?? 'UTC';
        $stripEmojis = $user->preferences['appearance']['strip_emojis'] ?? false;
        $filterType = $sourceType !== null && $sourceType !== 'all';

        $cards = [];
        foreach ($refs as $ref) {
            $email = $emails->get((int) $ref->key);
            if ($email === null) {
                continue;
            }

            $email->intelligence_score = (float) ($ref->meta['score'] ?? 0);
            $card = UpdateDTO::fromModel($email, $ref->meta['label'] ?? null, $tz, $stripEmojis)->toArray();

            if ($filterType && ($card['source_type'] ?? 'email') !== $sourceType) {
                continue;
            }

            $cards[$ref->key] = $card;
        }

        return $cards;
    }

    public function isSettled(array $card): bool
    {
        if (empty($card['read_at'])) {
            return false;
        }

        return ! in_array($card['source_id'] ?? null, $this->pulseSourceIds ?? [], false);
    }

    public function commit(User $user, array $shown, array $entering): void
    {
        // Spotlight rows already exist; nothing to record.
    }

    public function units(array $cards): array
    {
        if ($cards === []) {
            return [];
        }

        return $this->burstGrouper->process(collect(array_values($cards)))->values()->all();
    }

    public function unitKeys(array $unit): array
    {
        if (($unit['type'] ?? '') === 'burst') {
            return array_map(fn ($sub) => (string) $sub['id'], $unit['items'] ?? []);
        }

        return [(string) $unit['id']];
    }

    /**
     * Cards of a unit: the members of a burst, or the single card.
     *
     * @param  array<string, mixed>  $unit
     * @return array<int, array<string, mixed>>
     */
    protected function unitCards(array $unit): array
    {
        return ($unit['type'] ?? '') === 'burst' ? ($unit['items'] ?? []) : [$unit];
    }

    /**
     * Hydrated cards in the order of the refs.
     *
     * @param  list<FeedRef>  $refs
     * @param  array<string, array<string, mixed>>  $hydrated
     * @return array<int, array<string, mixed>>
     */
    protected function ordered(array $refs, array $hydrated): array
    {
        $cards = [];
        foreach ($refs as $ref) {
            if (isset($hydrated[$ref->key])) {
                $cards[] = $hydrated[$ref->key];
            }
        }

        return $cards;
    }

    protected function refFor(ExtractedEmail $item, int $userAgeDays): FeedRef
    {
        return new FeedRef((string) $item->id, [
            'label' => $this->engine->resolveLabel($item, $userAgeDays),
            'score' => (float) $item->intelligence_score,
            'source_id' => (int) $item->source_id,
        ]);
    }

    protected function userAgeDays(User $user): int
    {
        return (int) now()->diffInDays($user->created_at);
    }

    /**
     * Score the emails with the user's engagement and source weights. Items from sources
     * younger than the onboarding delay are dropped.
     *
     * @param  Collection<int, ExtractedEmail>  $items
     * @return Collection<int, ExtractedEmail>
     */
    protected function score(Collection $items, User $user, int $userAgeDays): Collection
    {
        $userId = $user->id;
        $weights = $this->engine->getIntelligenceWeights($userId);

        $sourceMetas = Source::query()
            ->whereIn('id', $items->pluck('source_id')->unique()->filter()->toArray())
            ->withEngagementCounts($userId)
            ->withUserSettings($userId)
            ->get()
            ->keyBy('id');

        $onboardingDelay = config('spotlight.guardrails.onboarding_delay_hours', 24);

        return $items->map(function ($item) use ($weights, $sourceMetas, $userAgeDays) {
            $source = $sourceMetas->get($item->source_id);
            $totalCount = (int) ($source?->total_emails_count ?? 0);
            $readCount = (int) ($source?->read_emails_count ?? 0);
            $isFavorite = (bool) ($source?->userSettings->first()?->is_favorite ?? false);

            $readRate = $totalCount > 0 ? ($readCount / $totalCount) : 0;
            $volumeFactor = min(1.0, log10(max(1, $totalCount)) / 2.5);
            $baseEngagement = ($readRate * 0.7 + $volumeFactor * 0.3) * 100;
            $affinityBoost = $isFavorite ? (100 - $baseEngagement) * 0.25 : 0;

            $scoreData = $this->scorer->score($item, [
                'base_engagement' => $baseEngagement,
                'affinity_boost' => $affinityBoost,
                'total_count' => $totalCount,
                'user_age_days' => $userAgeDays,
            ]);

            $item->intelligence_score = $scoreData['ranking'] * ($weights[$item->source_id] ?? 1.0);
            $item->label_score = $scoreData['label'];
            $item->source_age_hours = $scoreData['source_age_hours'] ?? 720;

            return $item;
        })->filter(fn ($item) => $item->source_age_hours >= $onboardingDelay)->values();
    }
}
