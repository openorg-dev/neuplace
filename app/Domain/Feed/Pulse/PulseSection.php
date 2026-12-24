<?php

namespace App\Domain\Feed\Pulse;

use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedRef;
use App\Domain\Feed\FeedSection;
use App\Models\PulseEvent;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Pulse\PulseEventRepository;
use Carbon\CarbonInterface;

/**
 * Pulse on the shared feed core. Candidates come from the Pulse engine (plus orphan recovery
 * from stored events); cards are read from `pulse_events`, whose state columns are authoritative.
 *
 * A ref key is the notice id (`p:{pulse_key}[:{source_id}]`). Meta holds `pulse_key`,
 * `source_id` and `fresh` (a new engine insight, as opposed to a recovered stored event).
 * A candidate ref carries its notice as payload until the card is committed.
 */
class PulseSection implements FeedSection
{
    public function __construct(
        protected NotificationService $notifications,
        protected PulseEventRepository $events,
    ) {}

    public function name(): string
    {
        return 'pulse';
    }

    public function staysCaughtUp(): bool
    {
        return false;
    }

    public function onePerSource(): bool
    {
        return false;
    }

    public function limit(User $user, FeedContext $context): int
    {
        if (! $user->showsPulse() || $user->isLearningSources()) {
            return 0;
        }

        return (int) config('pulse.limits.max_visible', 4);
    }

    public function room(User $user, array $shown, int $limit): int
    {
        $cards = $this->hydrate($user, $shown);
        $unsettled = count(array_filter($cards, fn (array $card) => ! $this->isSettled($card)));

        return $limit - $unsettled;
    }

    public function candidates(User $user): array
    {
        $refs = [];
        foreach ($this->notifications->getPulseCandidates($user->id) as $entry) {
            $notice = $entry['notice'];
            $sourceId = $notice['meta']['source_id'] ?? null;

            $refs[] = new FeedRef(
                (string) $notice['id'],
                [
                    'pulse_key' => (string) ($notice['meta']['pulse_key'] ?? ''),
                    'source_id' => $sourceId !== null && $sourceId !== '' ? (int) $sourceId : null,
                    'fresh' => (bool) $entry['fresh'],
                ],
                $notice,
            );
        }

        return $refs;
    }

    public function newCandidates(User $user, CarbonInterface $since): array
    {
        // The engine has no notion of "since": its output is the candidate list.
        return $this->candidates($user);
    }

    public function hydrate(User $user, array $refs, ?string $sourceType = null): array
    {
        if ($refs === []) {
            return [];
        }

        $events = PulseEvent::query()
            ->where('user_id', $user->id)
            ->whereIn('insight_key', array_values(array_unique(array_map(fn (FeedRef $ref) => (string) ($ref->meta['pulse_key'] ?? ''), $refs))))
            ->orderByDesc('shown_at')
            ->get()
            ->unique(fn (PulseEvent $event) => $this->keyFor($event))
            ->keyBy(fn (PulseEvent $event) => $this->keyFor($event));

        $lifetimeCutoff = now()->subHours(config('pulse.lifetimes.default', 48));
        $cards = [];

        foreach ($refs as $ref) {
            $event = $events->get($ref->key);

            if ($event === null) {
                // Not committed yet: a pending card is shown from the notice its ref carries.
                if ($ref->payload !== null) {
                    $cards[$ref->key] = $ref->payload;
                }

                continue;
            }

            if ($event->status !== 'unread' && $ref->payload !== null && ! $this->events->isSettled($event)) {
                // A fresh candidate the row no longer blocks: it will be recorded as a new showing.
                $cards[$ref->key] = $ref->payload;

                continue;
            }

            if (in_array($event->status, ['dismissed', 'expired'], true) || empty($event->payload)) {
                continue;
            }

            $card = $event->payload;
            unset($card['is_read']);

            if ($event->status === 'read' || $event->acted_at !== null) {
                $card['is_read'] = true;
            } elseif ($event->shown_at === null || $event->shown_at->lte($lifetimeCutoff)) {
                $card['is_expired'] = true;
            }

            $cards[$ref->key] = $card;
        }

        return $cards;
    }

    public function units(array $cards): array
    {
        return array_values($cards);
    }

    public function unitKeys(array $unit): array
    {
        return [(string) $unit['id']];
    }

    public function isSettled(array $card): bool
    {
        return ! empty($card['is_read']) || ! empty($card['is_expired']);
    }

    public function commit(User $user, array $shown, array $entering): void
    {
        $this->notifications->commitPulseList(
            $user,
            array_map(fn (FeedRef $ref) => $ref->key, $shown),
            array_values(array_map(
                fn (FeedRef $ref) => $ref->payload,
                array_filter($entering, fn (FeedRef $ref) => ! empty($ref->meta['fresh']) && $ref->payload !== null),
            )),
        );
    }

    protected function keyFor(PulseEvent $event): string
    {
        return 'p:'.$event->insight_key.($event->source_id !== null ? ':'.$event->source_id : '');
    }
}
