<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;

/**
 * Returns recent updates from the user's other followed sources in the same topic.
 * Queries topics via topicFor() so per-user tag overrides can be layered later.
 */
class RelatedSourcesService
{
    public const REASON_OK = 'ok';

    /** Auto-tagging is disabled for this user. */
    public const REASON_FEATURE_OFF = 'feature_off';

    /** Classification is queued or in progress. */
    public const REASON_PENDING = 'pending';

    /** Classification intentionally left topic empty (e.g. broad multi-topic domains). */
    public const REASON_NO_TOPIC = 'no_topic';

    public const REASON_NO_NEIGHBOURS = 'no_neighbours';

    public const REASON_NO_UPDATES = 'no_updates';

    /**
     * @return array{reason: string, topic: ?string, topic_label: ?string, updates: array<int, array<string, mixed>>}
     */
    public function updatesFromRelatedSources(User $user, int $sourceId, int $limit = 5): array
    {
        $source = Source::query()->forUser($user->id)->find($sourceId);

        if (! $source) {
            return $this->empty(self::REASON_NO_TOPIC);
        }

        $topic = $this->topicFor($user, $source);

        if ($topic === null) {
            return $this->empty($this->explainMissingTopic($user, $source));
        }

        $neighbourIds = $this->neighbourIds($user, $source, $topic);

        if ($neighbourIds === []) {
            return $this->empty(self::REASON_NO_NEIGHBOURS, $topic);
        }

        $updates = $this->recentUpdates($user, $neighbourIds, $limit);

        if ($updates === []) {
            return $this->empty(self::REASON_NO_UPDATES, $topic);
        }

        return [
            'reason' => self::REASON_OK,
            'topic' => $topic,
            'topic_label' => config("tagging.topics.{$topic}.label"),
            'updates' => $updates,
        ];
    }

    /**
     * Topic for this source for this user (entry point for personal tags).
     */
    protected function topicFor(User $user, Source $source): ?string
    {
        // Hide topics when auto-tagging is disabled even if a topic is stored on the source.
        if (! $user->usesAutoTagging()) {
            return null;
        }

        return $source->topic;
    }

    /**
     * Distinguish why no topic is available so the UI can show an accurate reason.
     */
    private function explainMissingTopic(User $user, Source $source): string
    {
        if (! ($user->preferences['auto_tagging'] ?? false)) {
            return self::REASON_FEATURE_OFF;
        }

        if (in_array($source->status_tagging, [Source::STATUS_PENDING, Source::STATUS_PROCESSING], true)) {
            return self::REASON_PENDING;
        }

        return self::REASON_NO_TOPIC;
    }

    /**
     * @return array<int, int>
     */
    private function neighbourIds(User $user, Source $source, string $topic): array
    {
        return Source::query()
            ->forUser($user->id)
            ->where('sources.id', '!=', $source->id)
            ->where('sources.topic', $topic)
            // Exclude sources the user has disabled.
            ->whereDoesntHave('userSettings', fn ($q) => $q->where('user_id', $user->id)->where('status', 'disabled')->whereNull('deleted_at'))
            ->pluck('sources.id')
            ->all();
    }

    /**
     * One latest update per neighbour source so a single high-volume source does not fill the list.
     *
     * @param  array<int, int>  $sourceIds
     * @return array<int, array<string, mixed>>
     */
    private function recentUpdates(User $user, array $sourceIds, int $limit): array
    {
        // Pick the top $limit sources by their latest update timestamp first.
        $latestPerSource = ExtractedEmail::query()
            ->where('user_id', $user->id)
            ->whereIn('source_id', $sourceIds)
            ->whereNull('deleted_at')
            ->selectRaw('source_id, MAX(sent_at) as latest_sent_at')
            ->groupBy('source_id')
            ->orderByDesc('latest_sent_at')
            ->limit($limit)
            ->get();

        if ($latestPerSource->isEmpty()) {
            return [];
        }

        $timezone = $user->timezone ?? 'UTC';
        $stripEmojis = (bool) ($user->preferences['appearance']['strip_emojis'] ?? false);

        return ExtractedEmail::query()
            ->with([
                'source.userSettings' => fn ($q) => $q->where('user_id', $user->id)
                    ->whereNull('deleted_at'),
            ])
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->where(function ($query) use ($latestPerSource) {
                foreach ($latestPerSource as $row) {
                    $query->orWhere(fn ($q) => $q
                        ->where('source_id', $row->source_id)
                        ->where('sent_at', $row->latest_sent_at));
                }
            })
            ->orderByDesc('sent_at')
            ->get()
            // Deduplicate in case a source has two updates with the exact same timestamp.
            ->unique('source_id')
            ->take($limit)
            ->map(fn (ExtractedEmail $update) => UpdateDTO::fromModel($update, null, $timezone, $stripEmojis)->toLeanArray())
            ->values()
            ->all();
    }

    /**
     * @return array{reason: string, topic: ?string, topic_label: ?string, updates: array<int, array<string, mixed>>}
     */
    private function empty(string $reason, ?string $topic = null): array
    {
        return [
            'reason' => $reason,
            'topic' => $topic,
            'topic_label' => $topic ? config("tagging.topics.{$topic}.label") : null,
            'updates' => [],
        ];
    }
}
