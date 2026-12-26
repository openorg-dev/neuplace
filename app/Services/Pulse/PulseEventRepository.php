<?php

namespace App\Services\Pulse;

use App\Models\PulseEvent;
use App\Models\User;
use Illuminate\Support\Collection;

class PulseEventRepository
{
    /**
     * Fetch all user pulse events and index them for rapid in-memory lookup.
     *
     * @return Collection indexed as [key:sourceId => PulseEvent]
     */
    public function load(User $user): Collection
    {
        return PulseEvent::query()
            ->where('user_id', $user->id)
            ->orderByDesc('dismissed_at') // 🛡️ Prioritize dismissed records
            ->latest('shown_at')
            ->get()
            ->groupBy(function ($event) {
                $sourceId = $event->source_id ?? 'global';

                return "{$event->insight_key}:{$sourceId}";
            })
            ->map(fn ($events) => $events->first());
    }

    /**
     * Record that an insight is being shown now.
     *
     * A row the user already acted on (or dismissed) and that is still on the list is left
     * untouched while it is inside its lifetime, so re-detecting the same insight cannot turn a read
     * card back into an unread one. Outside that window the showing counts as new.
     */
    public function record(User $user, string $key, ?int $sourceId, array $payload): void
    {
        $existing = PulseEvent::query()
            ->where('user_id', $user->id)
            ->where('insight_key', $key)
            ->when(
                $sourceId === null,
                fn ($q) => $q->whereNull('source_id'),
                fn ($q) => $q->where('source_id', $sourceId)
            )
            ->first();

        if ($existing && $this->isSettled($existing)) {
            return;
        }

        PulseEvent::updateOrCreate(
            [
                'user_id' => $user->id,
                'insight_key' => $key,
                'source_id' => $sourceId,
            ],
            [
                'shown_at' => now(),
                'payload' => $payload,
                'status' => 'unread',
                'acted_at' => null,
            ]
        );
    }

    /**
     * Whether the user already dealt with this row and the row has not yet aged out, so a
     * new showing of the same insight must not replace it. This is the one rule for "can it
     * come back": `record()` applies it, and so does the Pulse section when it hydrates.
     *
     * An expired row blocks only when the user had acted on it and it is inside its lifetime;
     * otherwise the engine's own cooldown decides when the insight may be detected again.
     */
    public function isSettled(PulseEvent $event): bool
    {
        if ($event->status === 'expired') {
            // The card already left the list. It blocks only if the user had acted on it and it
            // is still inside its lifetime; one that was never acted on, or is older, does not.
            return $event->acted_at !== null
                && $event->shown_at !== null
                && $event->shown_at->gt(now()->subHours(config('pulse.lifetimes.default', 48)));
        }

        if ($event->status === 'dismissed') {
            $hours = config('pulse.debug') ? 1 : 24;

            return $event->dismissed_at !== null && $event->dismissed_at->gt(now()->subHours($hours));
        }

        if ($event->status === 'read' || $event->acted_at !== null) {
            $lifetimeHours = config('pulse.lifetimes.default', 48);

            return $event->shown_at !== null && $event->shown_at->gt(now()->subHours($lifetimeHours));
        }

        return false;
    }

    public function hasRecentActivity(int $userId): bool
    {
        $lifetimeHours = config('pulse.lifetimes.default', 48);
        $since = now()->subHours($lifetimeHours);

        return PulseEvent::where('user_id', $userId)
            ->where(function ($q) use ($since) {
                $q->where('acted_at', '>=', $since)
                    ->orWhere('dismissed_at', '>=', $since);
            })
            ->exists();
    }
}
