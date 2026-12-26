<?php

namespace App\Domain\Feed;

use App\Cache\FeedSnapshotCache;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The shared rules for a home-page list, implemented once for every section.
 *
 * The snapshot holds references only (keys and small meta): the list that is shown, the
 * items waiting behind the banner, every key shown or offered so far (`seen`) and every key
 * the user dismissed (`hidden`). Read and dismissed state is never stored here; it is read
 * from the database whenever the list is hydrated.
 *
 * Reading a card, a finished sync or a poll never adds, removes or reorders the shown list.
 * Only `enter` drops settled cards, and only `swap` lets pending items in.
 *
 * @phpstan-type Snapshot array{shown: list<array<string, mixed>>, pending: list<array<string, mixed>>, seen: list<string>, hidden: list<string>, generated_at: string}
 * @phpstan-type View array{cards: list<array<string, mixed>>, has_new: bool, pending_count: int, caught_up: bool, busy: bool}
 */
class FeedSnapshotService
{
    /**
     * Page entry: reuse the snapshot (dropping settled cards) or build a new list.
     * With `$persist = false` nothing is written.
     *
     * @return View
     */
    public function enter(User $user, FeedSection $section, FeedContext $context, bool $persist = true, ?string $sourceType = null): array
    {
        $limit = $section->limit($user, $context);
        if ($limit <= 0) {
            return $this->emptyView();
        }

        $snapshot = $this->load($user, $section);

        if ($snapshot !== null) {
            $cards = $section->hydrate($user, $this->refs($snapshot['shown']), null);
            $kept = [];
            foreach ($this->refs($snapshot['shown']) as $ref) {
                $card = $cards[$ref->key] ?? null;
                if ($card !== null && ! $section->isSettled($card)) {
                    $kept[] = $ref;
                }
            }
            $kept = $this->sliceUnits($user, $section, $kept, $limit);

            if ($kept !== []) {
                $snapshot['shown'] = $this->arrays($kept);
                if ($persist) {
                    $this->store($user, $section, $snapshot);
                }

                return $this->viewOf($user, $section, $snapshot, $sourceType);
            }

            // Everything shown has been read or dismissed: the list stays empty ("all caught
            // up") until refresh finds new items for the banner or the snapshot expires.
            // Rebuilding here would pull in older items and bring dismissed ones back.
            if ($section->staysCaughtUp() && $snapshot['seen'] !== []) {
                $snapshot['shown'] = [];
                if ($persist) {
                    $this->store($user, $section, $snapshot);
                }

                return $this->viewOf($user, $section, $snapshot, $sourceType, true);
            }
        }

        return $this->coldBuild($user, $section, $limit, $persist, $sourceType, $snapshot !== null && $snapshot['shown'] !== [], $snapshot['generated_at'] ?? null);
    }

    /**
     * Whether a snapshot exists for this user and section.
     */
    public function exists(User $user, FeedSection $section): bool
    {
        return $this->load($user, $section) !== null;
    }

    /**
     * Render read. Writes nothing.
     *
     * @return View
     */
    public function view(User $user, FeedSection $section, FeedContext $context, ?string $sourceType = null): array
    {
        if ($section->limit($user, $context) <= 0) {
            return $this->emptyView();
        }

        $snapshot = $this->load($user, $section);

        return $snapshot === null ? $this->emptyView() : $this->viewOf($user, $section, $snapshot, $sourceType);
    }

    /**
     * A sync finished or a poll ran: recompute what waits behind the banner. The shown list is
     * not touched, and nothing happens when no snapshot exists (only `enter` builds one).
     * Returns whether anything is pending.
     */
    public function refresh(User $user, FeedSection $section, FeedContext $context): bool
    {
        $limit = $section->limit($user, $context);
        $snapshot = $limit > 0 ? $this->load($user, $section) : null;
        if ($snapshot === null) {
            return false;
        }

        // Keep the list calm: no new banner until the list has been up for a while. Items that
        // become eligible meanwhile are still found later, because newCandidates looks back to
        // the time the list was built.
        $quietMinutes = (int) config('feed.banner_quiet_minutes', 30);
        if (Carbon::parse($snapshot['generated_at'])->gt(now()->subMinutes($quietMinutes))) {
            return $snapshot['pending'] !== [];
        }

        $shown = $this->refs($snapshot['shown']);
        $oldPending = array_map(fn (FeedRef $ref) => $ref->key, $this->refs($snapshot['pending']));

        // Items offered by an earlier refresh stay eligible: pending is replaced, never appended to.
        $excluded = array_flip(array_merge(
            array_diff($snapshot['seen'], $oldPending),
            $snapshot['hidden'],
            array_map(fn (FeedRef $ref) => $ref->key, $shown),
        ));

        $room = $section->room($user, $shown, $limit);
        $pending = [];
        // One card per source: skip sources already on the list or already picked here.
        $takenSources = [];
        if ($section->onePerSource()) {
            foreach ($shown as $ref) {
                if (isset($ref->meta['source_id'])) {
                    $takenSources[$ref->meta['source_id']] = true;
                }
            }
        }
        if ($room > 0) {
            foreach ($section->newCandidates($user, Carbon::parse($snapshot['generated_at'])) as $ref) {
                if (isset($excluded[$ref->key])) {
                    continue;
                }
                $sourceId = $ref->meta['source_id'] ?? null;
                if ($section->onePerSource() && $sourceId !== null) {
                    if (isset($takenSources[$sourceId])) {
                        continue;
                    }
                    $takenSources[$sourceId] = true;
                }
                $excluded[$ref->key] = true;
                $pending[] = $ref;
                if (count($pending) >= $room) {
                    break;
                }
            }
        }

        $newPending = $this->arrays($pending);
        $seen = array_values(array_unique(array_merge($snapshot['seen'], array_map(fn (FeedRef $ref) => $ref->key, $pending))));

        if ($newPending !== $snapshot['pending'] || $seen !== $snapshot['seen']) {
            $snapshot['pending'] = $newPending;
            $snapshot['seen'] = $seen;
            $this->store($user, $section, $snapshot);
        }

        return $pending !== [];
    }

    /**
     * Banner click: settled cards leave, pending ones enter, and the new list is committed.
     *
     * @return View
     */
    public function swap(User $user, FeedSection $section, FeedContext $context, ?string $sourceType = null): array
    {
        $limit = $section->limit($user, $context);
        if ($limit <= 0) {
            return $this->emptyView();
        }

        $snapshot = $this->load($user, $section);
        if ($snapshot === null) {
            // The snapshot expired while the banner was on screen: build the list instead.
            return $this->enter($user, $section, $context, true, $sourceType);
        }

        $kept = $this->unsettled($user, $section, $this->refs($snapshot['shown']));
        $entering = $this->unsettled($user, $section, $this->refs($snapshot['pending']));
        $shown = $this->sliceUnits($user, $section, array_merge($kept, $entering), $limit);
        $enteringKeys = array_flip(array_map(fn (FeedRef $ref) => $ref->key, $entering));
        $entered = array_values(array_filter($shown, fn (FeedRef $ref) => isset($enteringKeys[$ref->key])));

        $section->commit($user, $shown, $entered);

        $snapshot['shown'] = $this->arrays(array_map(fn (FeedRef $ref) => $ref->withoutPayload(), $shown));
        $snapshot['pending'] = [];
        $snapshot['seen'] = array_values(array_unique(array_merge(
            $snapshot['seen'],
            array_map(fn (FeedRef $ref) => $ref->key, $shown),
        )));
        $snapshot['generated_at'] = now()->toIso8601String();
        $this->store($user, $section, $snapshot);

        return $this->viewOf($user, $section, $snapshot, $sourceType);
    }

    /**
     * Dismiss: the item leaves the shown and pending lists and is not offered again until
     * the snapshot expires. Anything section-specific (persisting a dismissal) is the caller's.
     */
    public function hide(User $user, FeedSection $section, string $key): void
    {
        $snapshot = $this->load($user, $section);
        if ($snapshot === null) {
            return;
        }

        $drop = fn (array $ref) => $ref['key'] !== $key;
        $snapshot['shown'] = array_values(array_filter($snapshot['shown'], $drop));
        $snapshot['pending'] = array_values(array_filter($snapshot['pending'], $drop));
        $snapshot['hidden'] = array_values(array_unique([...$snapshot['hidden'], $key]));
        $this->store($user, $section, $snapshot);
    }

    /**
     * @return View
     */
    protected function coldBuild(User $user, FeedSection $section, int $limit, bool $persist, ?string $sourceType, bool $hadShown = false, ?string $staleGeneratedAt = null): array
    {
        $lock = Cache::lock("feed:{$user->id}:{$section->name()}:building", 10);

        try {
            // Another request is building: wait briefly for it instead of building twice.
            $lock->block(3);
        } catch (LockTimeoutException) {
            return $this->emptyView(busy: true);
        }

        try {
            // Another process may have built the list while we waited. The stale snapshot
            // that sent us here (same generated_at) does not count.
            $existing = $persist ? $this->load($user, $section) : null;
            if ($existing !== null && $existing['shown'] !== [] && $existing['generated_at'] !== $staleGeneratedAt) {
                return $this->viewOf($user, $section, $existing, $sourceType);
            }

            $shown = $this->sliceUnits($user, $section, $section->candidates($user), $limit);
            $snapshot = [
                'shown' => $this->arrays(array_map(fn (FeedRef $ref) => $ref->withoutPayload(), $shown)),
                'pending' => [],
                'seen' => array_map(fn (FeedRef $ref) => $ref->key, $shown),
                'hidden' => [],
                'generated_at' => now()->toIso8601String(),
            ];

            if ($persist) {
                $section->commit($user, $shown, $shown);
                $this->store($user, $section, $snapshot);
            }

            return $this->viewOf($user, $section, $snapshot, $sourceType, $hadShown);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  Snapshot  $snapshot
     * @return View
     */
    protected function viewOf(User $user, FeedSection $section, array $snapshot, ?string $sourceType, bool $hadShown = false): array
    {
        $shown = $this->refs($snapshot['shown']);
        $hydrated = $section->hydrate($user, $shown, $sourceType);

        $cards = [];
        foreach ($shown as $ref) {
            if (isset($hydrated[$ref->key])) {
                $cards[] = $hydrated[$ref->key];
            }
        }
        $cards = $section->units($cards);

        // A banner never advertises an item that is already gone or read.
        $pending = $this->unsettled($user, $section, $this->refs($snapshot['pending']));

        return [
            'cards' => $cards,
            'has_new' => $pending !== [],
            'pending_count' => count($pending),
            // Nothing left to show, but something was shown before: "all caught up".
            'caught_up' => $cards === [] && ($hadShown || $snapshot['seen'] !== []),
            'busy' => false,
        ];
    }

    /**
     * The refs that make up the first `$limit` units, in their original order. A burst
     * counts as one unit however many refs it holds.
     *
     * @param  list<FeedRef>  $refs
     * @return list<FeedRef>
     */
    protected function sliceUnits(User $user, FeedSection $section, array $refs, int $limit): array
    {
        if ($refs === []) {
            return [];
        }

        $hydrated = $section->hydrate($user, $refs, null);
        $cards = [];
        foreach ($refs as $ref) {
            if (isset($hydrated[$ref->key])) {
                $cards[] = $hydrated[$ref->key];
            }
        }

        $keep = [];
        foreach (array_slice($section->units($cards), 0, $limit) as $unit) {
            foreach ($section->unitKeys($unit) as $key) {
                $keep[$key] = true;
            }
        }

        return array_values(array_filter($refs, fn (FeedRef $ref) => isset($keep[$ref->key])));
    }

    /**
     * Refs whose card still exists and has not settled, in the given order.
     *
     * @param  list<FeedRef>  $refs
     * @return list<FeedRef>
     */
    protected function unsettled(User $user, FeedSection $section, array $refs): array
    {
        if ($refs === []) {
            return [];
        }

        $cards = $section->hydrate($user, $refs, null);

        return array_values(array_filter(
            $refs,
            fn (FeedRef $ref) => isset($cards[$ref->key]) && ! $section->isSettled($cards[$ref->key]),
        ));
    }

    /**
     * @return Snapshot|null
     */
    protected function load(User $user, FeedSection $section): ?array
    {
        $snapshot = FeedSnapshotCache::get($user->id, $section->name());

        if (! is_array($snapshot)) {
            return null;
        }

        return [
            'shown' => $snapshot['shown'] ?? [],
            'pending' => $snapshot['pending'] ?? [],
            'seen' => $snapshot['seen'] ?? [],
            'hidden' => $snapshot['hidden'] ?? [],
            'generated_at' => $snapshot['generated_at'] ?? now()->toIso8601String(),
        ];
    }

    /**
     * @param  Snapshot  $snapshot
     */
    protected function store(User $user, FeedSection $section, array $snapshot): void
    {
        FeedSnapshotCache::put($user->id, $snapshot, $section->name());
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<FeedRef>
     */
    protected function refs(array $items): array
    {
        return array_map(fn (array $item) => FeedRef::fromArray($item), $items);
    }

    /**
     * @param  list<FeedRef>  $refs
     * @return list<array<string, mixed>>
     */
    protected function arrays(array $refs): array
    {
        return array_map(fn (FeedRef $ref) => $ref->toArray(), $refs);
    }

    /**
     * @return View
     */
    protected function emptyView(bool $busy = false): array
    {
        return ['cards' => [], 'has_new' => false, 'pending_count' => 0, 'caught_up' => false, 'busy' => $busy];
    }
}
