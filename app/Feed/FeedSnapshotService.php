<?php

namespace App\Feed;

use App\Cache\FeedSnapshotCache;
use App\Models\User;
use Carbon\Carbon;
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
 * @phpstan-type View array{cards: list<array<string, mixed>>, has_new: bool}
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
            $kept = array_slice($kept, 0, $limit);

            if ($kept !== []) {
                $snapshot['shown'] = $this->arrays($kept);
                if ($persist) {
                    $this->store($user, $section, $snapshot);
                }

                return $this->viewOf($user, $section, $snapshot, $sourceType);
            }
        }

        return $this->coldBuild($user, $section, $limit, $persist, $sourceType);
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
        if ($room > 0) {
            foreach ($section->newCandidates($user, Carbon::parse($snapshot['generated_at'])) as $ref) {
                if (isset($excluded[$ref->key])) {
                    continue;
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
        $snapshot = $limit > 0 ? $this->load($user, $section) : null;
        if ($snapshot === null) {
            return $this->emptyView();
        }

        $kept = $this->unsettled($user, $section, $this->refs($snapshot['shown']));
        $entering = $this->unsettled($user, $section, $this->refs($snapshot['pending']));
        $shown = array_slice(array_merge($kept, $entering), 0, $limit);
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
    protected function coldBuild(User $user, FeedSection $section, int $limit, bool $persist, ?string $sourceType): array
    {
        $lock = Cache::lock("feed:{$user->id}:{$section->name()}:building", 10);
        if (! $lock->get()) {
            // Another request is building; show nothing rather than build twice.
            return $this->emptyView();
        }

        try {
            // Another process may have written while we waited for the lock.
            $existing = $persist ? $this->load($user, $section) : null;
            if ($existing !== null && $existing['shown'] !== []) {
                return $this->viewOf($user, $section, $existing, $sourceType);
            }

            $shown = array_slice($section->candidates($user), 0, $limit);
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

            return $this->viewOf($user, $section, $snapshot, $sourceType);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  Snapshot  $snapshot
     * @return View
     */
    protected function viewOf(User $user, FeedSection $section, array $snapshot, ?string $sourceType): array
    {
        $shown = $this->refs($snapshot['shown']);
        $hydrated = $section->hydrate($user, $shown, $sourceType);

        $cards = [];
        foreach ($shown as $ref) {
            if (isset($hydrated[$ref->key])) {
                $cards[] = $hydrated[$ref->key];
            }
        }

        // A banner never advertises an item that is already gone or read.
        $pending = $this->unsettled($user, $section, $this->refs($snapshot['pending']));

        return ['cards' => $cards, 'has_new' => $pending !== []];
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
    protected function emptyView(): array
    {
        return ['cards' => [], 'has_new' => false];
    }
}
