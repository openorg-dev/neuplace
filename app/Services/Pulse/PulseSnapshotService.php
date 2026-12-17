<?php

namespace App\Services\Pulse;

use App\Cache\PulseSnapshotCache;
use App\Models\PulseEvent;
use App\Models\User;
use App\Services\NotificationService;

/**
 * Keeps the Pulse list a user is looking at stable.
 *
 * The list is a snapshot of (insight key, source id) pairs. Reading a card, a finished sync
 * or a background refresh never adds, removes or reorders it. Settled cards (read, dismissed,
 * expired or past their lifetime) leave on the next page entry, and new candidates wait as
 * "pending" until the user swaps them in.
 *
 * @phpstan-type Pair array{key: string, source_id: int|null}
 */
class PulseSnapshotService
{
    public function __construct(
        protected NotificationService $notifications,
    ) {}

    /**
     * Page entry: reuse the snapshot (dropping settled cards) or build a new list.
     *
     * @return array{cards: array<int, array<string, mixed>>, has_new: bool}
     */
    public function enter(User $user): array
    {
        $snapshot = PulseSnapshotCache::get($user->id);

        if (is_array($snapshot)) {
            $cards = $this->cardsFor($user, $snapshot['items'] ?? []);

            if ($cards !== []) {
                $pending = $snapshot['pending'] ?? [];
                $this->save($user, $cards, $pending);

                return ['cards' => $cards, 'has_new' => $pending !== []];
            }
        }

        return ['cards' => $this->build($user), 'has_new' => false];
    }

    /**
     * A sync finished: hold anything new as pending. The visible list is not touched.
     *
     * @param  array<int, array<string, mixed>>  $visibleCards
     */
    public function refresh(User $user, array $visibleCards): bool
    {
        $pending = array_map(
            fn (array $entry) => $this->pairOf($entry['notice']),
            $this->selectNew($user, $visibleCards)
        );

        $this->save($user, $visibleCards, $pending);

        return $pending !== [];
    }

    /**
     * Banner click: settled cards leave, pending ones enter, and the new list is committed.
     *
     * @param  array<int, array<string, mixed>>  $visibleCards
     * @return array<int, array<string, mixed>>
     */
    public function swap(User $user, array $visibleCards): array
    {
        $kept = $this->cardsFor($user, array_map(fn (array $card) => $this->pairOf($card), $visibleCards));
        $new = $this->selectNew($user, $visibleCards);
        $newNotices = array_column($new, 'notice');
        $shown = array_slice(array_merge($kept, $newNotices), 0, (int) config('pulse.limits.max_visible', 4));

        $this->notifications->commitPulseList(
            $user,
            array_column($shown, 'id'),
            array_column(array_filter($new, fn (array $entry) => $entry['fresh']), 'notice'),
        );

        $cards = $this->cardsFor($user, array_map(fn (array $notice) => $this->pairOf($notice), $shown));
        $this->save($user, $cards, []);

        return $cards;
    }

    /**
     * A card was dismissed: it alone leaves the snapshot.
     *
     * @param  array<string, mixed>  $notice
     */
    public function forget(User $user, array $notice): void
    {
        $snapshot = PulseSnapshotCache::get($user->id);
        if (! is_array($snapshot)) {
            return;
        }

        $pair = $this->pairOf($notice);
        $keep = fn (array $candidate) => $candidate !== $pair;

        PulseSnapshotCache::put($user->id, [
            'items' => array_values(array_filter($snapshot['items'] ?? [], $keep)),
            'pending' => array_values(array_filter($snapshot['pending'] ?? [], $keep)),
            'generated_at' => $snapshot['generated_at'] ?? now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function build(User $user): array
    {
        $entries = $this->notifications->getPulseCandidates($user->id, includeRead: false);
        $notices = array_column($entries, 'notice');

        $this->notifications->commitPulseList(
            $user,
            array_column($notices, 'id'),
            array_column(array_filter($entries, fn (array $entry) => $entry['fresh']), 'notice'),
        );

        $cards = $this->cardsFor($user, array_map(fn (array $notice) => $this->pairOf($notice), $notices));
        $this->save($user, $cards, []);

        return $cards;
    }

    /**
     * Candidates that are not on the list yet and fit in the room left once settled cards are gone.
     *
     * @param  array<int, array<string, mixed>>  $visibleCards
     * @return array<int, array{notice: array<string, mixed>, fresh: bool}>
     */
    protected function selectNew(User $user, array $visibleCards): array
    {
        $visiblePairs = array_map(fn (array $card) => $this->pairOf($card), $visibleCards);
        $room = (int) config('pulse.limits.max_visible', 4)
            - count(array_filter($visibleCards, fn (array $card) => empty($card['is_read'])));

        if ($room <= 0) {
            return [];
        }

        $new = [];
        foreach ($this->notifications->getPulseCandidates($user->id, includeRead: false) as $entry) {
            if (in_array($this->pairOf($entry['notice']), $visiblePairs, true)) {
                continue;
            }
            $new[] = $entry;
        }

        return array_slice($new, 0, $room);
    }

    /**
     * Cards for the given pairs, in order, read from their stored events. Settled cards are dropped.
     *
     * @param  array<int, array{key: string, source_id: int|null}>  $pairs
     * @return array<int, array<string, mixed>>
     */
    protected function cardsFor(User $user, array $pairs): array
    {
        if ($pairs === []) {
            return [];
        }

        $events = PulseEvent::query()
            ->where('user_id', $user->id)
            ->whereIn('insight_key', array_unique(array_column($pairs, 'key')))
            ->orderByDesc('shown_at')
            ->get()
            ->unique(fn (PulseEvent $event) => $event->insight_key.':'.($event->source_id ?? ''))
            ->keyBy(fn (PulseEvent $event) => $event->insight_key.':'.($event->source_id ?? ''));

        $lifetimeCutoff = now()->subHours(config('pulse.lifetimes.default', 48));
        $cards = [];

        foreach ($pairs as $pair) {
            $event = $events->get($pair['key'].':'.($pair['source_id'] ?? ''));

            if (! $event || empty($event->payload)) {
                continue;
            }
            if ($event->status !== 'unread' || $event->acted_at !== null || $event->shown_at->lte($lifetimeCutoff)) {
                continue;
            }

            $cards[] = $event->payload;
        }

        return $cards;
    }

    /**
     * @param  array<int, array<string, mixed>>  $cards
     * @param  array<int, array{key: string, source_id: int|null}>  $pending
     */
    protected function save(User $user, array $cards, array $pending): void
    {
        PulseSnapshotCache::put($user->id, [
            'items' => array_map(fn (array $card) => $this->pairOf($card), $cards),
            'pending' => $pending,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $notice
     * @return array{key: string, source_id: int|null}
     */
    protected function pairOf(array $notice): array
    {
        $sourceId = $notice['meta']['source_id'] ?? null;

        return [
            'key' => (string) ($notice['meta']['pulse_key'] ?? ''),
            'source_id' => $sourceId !== null && $sourceId !== '' ? (int) $sourceId : null,
        ];
    }
}
