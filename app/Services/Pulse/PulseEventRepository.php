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

    public function record(User $user, string $key, ?int $sourceId, array $payload): void
    {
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
