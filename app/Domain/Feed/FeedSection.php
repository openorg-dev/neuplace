<?php

namespace App\Domain\Feed;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * What one home-page list (Pulse, Spotlight) supplies to the shared snapshot rules.
 * Selection methods are pure: they never write.
 */
interface FeedSection
{
    /**
     * Section name; the snapshot cache key suffix.
     */
    public function name(): string;

    /**
     * Whether the list shows at most one card per source (read from the ref's `source_id` meta).
     */
    public function onePerSource(): bool;

    /**
     * Whether a list the user has read through stays empty ("all caught up") until the banner
     * offers new items or the snapshot expires, instead of being rebuilt on the next entry.
     */
    public function staysCaughtUp(): bool;

    /**
     * How many units the list may show now. 0 hides the section (feature off, learning
     * period, no room at all); every shared method then returns an empty list and no banner.
     */
    public function limit(User $user, FeedContext $context): int;

    /**
     * Free units left once settled refs are gone, counted in the section's own visual
     * units (Spotlight counts bursts as one).
     *
     * @param  list<FeedRef>  $shown
     */
    public function room(User $user, array $shown, int $limit): int;

    /**
     * Ranked candidates for a first build. No writes.
     *
     * @return list<FeedRef>
     */
    public function candidates(User $user): array;

    /**
     * Candidates that appeared since the list was built. No writes.
     *
     * @return list<FeedRef>
     */
    public function newCandidates(User $user, CarbonInterface $since): array;

    /**
     * Cards for the given refs, keyed by ref key, read from the database. Refs whose row is
     * gone, trashed or excluded are left out; read and dismissed state comes from the row.
     * A ref that carries a payload and has no row yet hydrates from that payload.
     *
     * @param  list<FeedRef>  $refs
     * @return array<string, array<string, mixed>>
     */
    public function hydrate(User $user, array $refs, ?string $sourceType = null): array;

    /**
     * What the user sees for cards in list order: Pulse shows each card, Spotlight folds a
     * burst of emails from one source into one unit. Limits and room count these units.
     *
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    public function units(array $cards): array;

    /**
     * Ref keys of the cards inside one unit.
     *
     * @param  array<string, mixed>  $unit
     * @return list<string>
     */
    public function unitKeys(array $unit): array;

    /**
     * Whether a hydrated card has left the list for good (read, acted on, expired).
     *
     * @param  array<string, mixed>  $card
     */
    public function isSettled(array $card): bool;

    /**
     * Persist what the list now shows. Pulse records its new cards and expires the ones that
     * left; Spotlight has nothing to do because its rows already exist.
     *
     * @param  list<FeedRef>  $shown
     * @param  list<FeedRef>  $entering
     */
    public function commit(User $user, array $shown, array $entering): void;
}
