<?php

namespace App\Services\Pulse\DTO;

use Illuminate\Support\Collection;

class PulseDataset
{
    /**
     * @param  Collection<SourceMetrics>  $sources
     * @param  Collection  $pulseEvents  (Memory-indexed: key:sourceId)
     * @param  Collection  $sourcesMeta  (Source models with userSettings eager loaded)
     */
    public function __construct(
        public Collection $sources,
        public GlobalMetrics $global,
        public Collection $pulseEvents,
        public Collection $sourcesMeta,
    ) {}

    /**
     * Check if an insight for a specific key (and optional source) has been shown recently.
     */
    public function wasShownRecently(string $key, ?int $sourceId = null, int $minutes = 60): bool
    {
        $lookupKey = $key.':'.($sourceId ?? 'global');
        $event = $this->pulseEvents->get($lookupKey);

        if (! $event) {
            return false;
        }

        return $event->shown_at->gt(now()->subMinutes($minutes));
    }

    /**
     * Check if an insight was actively dismissed by the user.
     */
    public function wasDismissedRecently(string $key, ?int $sourceId = null, ?int $hours = null): bool
    {
        $lookupKey = $key.':'.($sourceId ?? 'global');
        $event = $this->pulseEvents->get($lookupKey);

        if ($hours === null) {
            $hours = config('pulse.debug') ? 1 : 24;
        }

        if (! $event || $event->status !== 'dismissed') {
            return false;
        }

        $lastInteraction = $event->dismissed_at;

        if (! $lastInteraction) {
            return false;
        }

        return $lastInteraction->gt(now()->subHours($hours));
    }

    /**
     * Helper to check if an insight exists at all in the event history.
     */
    public function hasBeenShown(string $key, ?int $sourceId = null): bool
    {
        $lookupKey = $key.':'.($sourceId ?? 'global');

        return $this->pulseEvents->has($lookupKey);
    }
}
