<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Jobs\ClassifySourceJob;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiSettings;

/**
 * Single entry point for triggering source classification.
 *
 * When a specific user triggers dispatch, consent is checked at runtime inside
 * ClassifySourceJob. When picking among subscribers, consent is checked here
 * because the chosen subscriber determines who the job runs for.
 */
final class SourceClassificationDispatcher
{
    public static function isConfigured(): bool
    {
        return config('services.source_classifier', 'gemini') !== 'gemini'
            || app(AiSettings::class)->isConfigured();
    }

    public static function dispatchFor(Source $source, int $userId): bool
    {
        if (! self::isConfigured() || ! self::needsClassification($source)) {
            return false;
        }

        ClassifySourceJob::dispatch($source->id, $userId)->onQueue('low');

        return true;
    }

    /**
     * Queue classification on behalf of any consenting subscriber when no
     * specific user triggered it (e.g. RSS metadata jobs).
     */
    public static function dispatchForAnySubscriber(Source $source): bool
    {
        if (! self::needsClassification($source)) {
            return false;
        }

        $userId = self::consentingSubscriberId($source);

        if ($userId === null) {
            return false;
        }

        return self::dispatchFor($source, $userId);
    }

    /**
     * Trigger classification when a user subscribes to an existing source whose
     * metadata fetch has already finished (success or failure).
     *
     * Checks in-memory state before querying user opt-in to avoid extra DB
     * lookups during bulk YouTube imports.
     */
    public static function dispatchForNewSubscriber(Source $source, int $userId): bool
    {
        $metaFinished = in_array(
            $source->status_meta,
            [Source::STATUS_SUCCESS, Source::STATUS_FAILED],
            true,
        );

        if (! $metaFinished || ! self::needsClassification($source)) {
            return false;
        }

        if (! self::hasOptedIn($userId)) {
            return false;
        }

        return self::dispatchFor($source, $userId);
    }

    /**
     * Re-classify only untagged sources when a description arrives or changes,
     * so already-tagged sources keep stable topics.
     */
    public static function dispatchForNewDescription(Source $source, int $userId): bool
    {
        if (! self::isConfigured()) {
            return false;
        }

        $classifiedWithoutTopic = ! self::needsClassification($source)
            && $source->topic === null
            && filled($source->description);

        if (! $classifiedWithoutTopic) {
            return self::dispatchFor($source, $userId);
        }

        ClassifySourceJob::dispatch($source->id, $userId, force: true)->onQueue('low');

        return true;
    }

    public static function hasOptedIn(int $userId): bool
    {
        $user = User::find($userId);

        if (! $user) {
            return false;
        }

        return $user->acceptsAiProvider(app(AiSettings::class)->activeProvider());
    }

    /**
     * Skip already-classified sources here as well as in the job to avoid
     * flooding the queue during syncs.
     */
    private static function needsClassification(Source $source): bool
    {
        return $source->status_tagging !== Source::STATUS_SUCCESS;
    }

    private static function consentingSubscriberId(Source $source): ?int
    {
        $subscriberIds = UserSourceSetting::where('source_id', $source->id)->pluck('user_id');

        if ($subscriberIds->isEmpty()) {
            return null;
        }

        $provider = app(AiSettings::class)->activeProvider();

        foreach (User::whereIn('id', $subscriberIds)->get() as $user) {
            if ($user->acceptsAiProvider($provider)) {
                return (int) $user->id;
            }
        }

        return null;
    }
}
