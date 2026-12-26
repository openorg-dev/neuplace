<?php

namespace App\Services\Viewer;

use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Support\Facades\Auth;

class SourcePayloadBuilder
{
    /**
     * Build a consistent stack payload for a single source.
     */
    public static function build(
        int|string|Source $source,
        array $overrides = [],
        ?UserSourceSetting $setting = null
    ): array {
        $sourceModel = self::resolveSource($source);
        if (! $sourceModel) {
            return [];
        }

        $userSetting = func_num_args() >= 3 ? $setting : self::getUserSetting($sourceModel->id);
        $sourceData = self::buildSourceObject($sourceModel, $userSetting);
        $stateFields = self::buildStateFields($userSetting);

        return array_merge([
            'type' => 'list',
            'title' => $userSetting?->custom_name ?? $sourceModel->display_name ?? $sourceModel->source_name,
            'sourceId' => $sourceModel->id,
            'sourceSlug' => $sourceModel->slug,
            'url' => route('sources.viewer', $sourceModel->slug),
            'context' => 'sources',
            'source' => $sourceData,
        ], $stateFields, $overrides);
    }

    /**
     * Build payloads in batch to avoid N+1 queries when rendering lists.
     */
    public static function buildBatch(array $sourceIds): array
    {
        $sourceIds = array_values(array_unique(array_filter(array_map('intval', $sourceIds))));
        if ($sourceIds === []) {
            return [];
        }

        $sources = Source::whereIn('id', $sourceIds)
            ->when(Auth::check(), fn ($q) => $q->withEngagementCounts(Auth::id())->orderByLastEmailSent(Auth::id()))
            ->get()->keyBy('id');
        $settings = UserSourceSetting::where('user_id', Auth::id())
            ->whereIn('source_id', $sourceIds)
            ->get()
            ->keyBy('source_id');

        $results = [];
        foreach ($sourceIds as $id) {
            $model = $sources->get($id);
            if (! $model) {
                continue;
            }
            $setting = $settings->get($id);
            $results[$id] = array_merge([
                'type' => 'list',
                'title' => $setting?->custom_name ?? $model->display_name ?? $model->source_name,
                'sourceId' => $model->id,
                'sourceSlug' => $model->slug,
                'url' => route('sources.viewer', $model->slug),
                'context' => 'sources',
                'source' => self::buildSourceObject($model, $setting),
            ], self::buildStateFields($setting));
        }

        return $results;
    }

    /**
     * Single source of truth for the UI source payload.
     */
    protected static function buildSourceObject(Source $source, ?UserSourceSetting $setting): array
    {
        return [
            'id' => $source->id,
            'name' => $setting?->custom_name ?? $source->display_name ?? $source->source_name,
            'domain' => $setting?->custom_domain ?? $source->primary_domain ?? 'No domain',
            'slug' => $source->slug,
            'source_name' => $source->source_name,
            'primary_domain' => $source->primary_domain,
            'avatar_url' => $source->avatar_url,       // Model accessor (includes yt3 ORB handling)
            'source_type' => $source->source_type,
            'origin' => $source->origin,
            'tag' => app(TaggingVocabulary::class)->displayTagFor(
                $source->topic,
                $source->purpose,
                $source->status_tagging,
                Auth::user(),
            ),
            'is_favorite' => (bool) ($setting?->is_favorite ?? false),
            'is_disabled' => (bool) ($setting?->status === 'disabled'),
            'is_watched' => (bool) ($setting?->watchlist_type !== null),
            'latest_sent_at' => $source->last_email_sent,
            'watchlist_type' => $setting?->watchlist_type,
            'metrics' => [
                'unread_count' => $source->unread_count ?? $source->unread_emails_count ?? 0,
                'monthly_volume' => $source->monthly_volume ?? 0,
                'today_count' => $source->today_count ?? 0,
                'engagement_rate' => $source->engagement_rate ?? 0,
                'total_count' => $source->total_count ?? $source->total_emails_count ?? 0,
            ],
        ];
    }

    /**
     * Top-level boolean state fields read by topbar icons.
     */
    protected static function buildStateFields(?UserSourceSetting $setting): array
    {
        return [
            'isSourceFavorited' => (bool) ($setting?->is_favorite ?? false),
            'isSourceWatched' => (bool) ($setting?->watchlist_type !== null),
            'isSourceDisabled' => (bool) ($setting?->status === 'disabled'),
        ];
    }

    protected static function resolveSource(int|string|Source $source): ?Source
    {
        if ($source instanceof Source) {
            return $source;
        }

        return Source::query()
            ->when(is_int($source), fn ($q) => $q->where('id', $source))
            ->when(is_string($source), fn ($q) => $q->where('slug', $source))
            ->when(Auth::check(), fn ($q) => $q->withEngagementCounts(Auth::id())->orderByLastEmailSent(Auth::id()))
            ->first();
    }

    protected static function getUserSetting(int $sourceId): ?UserSourceSetting
    {
        $userId = Auth::id();
        if (! $userId) {
            return null;
        }

        return UserSourceSetting::where('user_id', $userId)
            ->where('source_id', $sourceId)
            ->first();
    }
}
