<?php

namespace App\Services\Presenters;

use App\Enums\SourceType;
use App\Models\Source;
use App\Models\User;
use App\Services\Resolvers\SourceBadgeResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SourceSpotlightPresenter
{
    public function __construct(
        private SourceBadgeResolver $badgeResolver
    ) {}

    /**
     * Maps a collection of Source models into UI-friendly arrays.
     */
    public function present(Collection $sources, ?User $user = null): array
    {
        return $sources->values()->map(function ($source) use ($user) {
            $isPrimary = ! ($source->is_backfill ?? false);

            return $this->presentSource($source, $user, $isPrimary);
        })->toArray();
    }

    /**
     * Groups spotlight sources into semantic categories (Trending, New, Hidden Gems).
     */
    public function presentGrouped(Collection $sources, ?User $user = null): array
    {
        $presented = $sources->map(fn ($source) => $this->presentSource($source, $user, ! ($source->is_backfill ?? false)));

        return [
            'trending' => $presented->filter(fn ($s) => in_array($s['badge'], ['Spiking', 'Trending']))->values()->toArray(),
            'new' => $presented->filter(fn ($s) => $s['badge'] === 'New')->values()->toArray(),
            'gems' => $presented->filter(fn ($s) => $s['badge'] === 'Hidden Gem')->values()->toArray(),
            'recommended' => $presented->filter(fn ($s) => $s['badge'] === 'Recommended')->values()->toArray(),
        ];
    }

    public function presentSource(Source $source, ?User $user, bool $isPrimary = false): array
    {
        $insights = $source->insights;
        $isBackfill = (bool) ($source->is_backfill ?? false);
        $badge = $this->badgeResolver->resolve($source, $insights, $user, $isBackfill, $isPrimary);

        $sentAt = $source->last_email_sent;
        $timeAgo = $sentAt ? Carbon::parse($sentAt)->diffForHumans(short: true) : 'Active';

        return [
            'id' => $source->id,
            'name' => $source->display_name,
            'slug' => $source->slug,
            'badge' => $badge['label'],
            'badge_color' => $badge['color'],
            'meta' => $this->resolveMeta($insights),
            'time_ago' => $timeAgo,
            'is_primary_signal' => $isPrimary,
            'is_rss' => $source->source_type === SourceType::Rss,
            'insight_score' => (int) (($insights->spotlight_score ?? 0) * 100),
            'source' => [
                'id' => $source->id,
                'name' => $source->display_name,
                'slug' => $source->slug,
                'domain' => $source->display_domain,
                'avatar_url' => $source->avatar_url,
                'source_icon' => $source->source_icon,
                'is_favorite' => $source->isFavorited($user),
                'is_disabled' => $source->is_disabled,
                'latest_sent_at' => $source->last_email_sent,
                'unread_count' => $source->unread_emails_count ?? 0,
                'read_count' => $source->read_emails_count ?? 0,
                'total_count' => $source->total_emails_count ?? 0,
                'engaged_count' => $source->engaged_emails_count ?? 0,
                'is_new' => ($badge['label'] === 'New'),
                'badge' => $badge['label'],
                'badge_color' => $badge['color'],
                'insights' => $insights ? (array) $insights : [],
                'top_signals' => $insights->top_signals ?? [],
                'is_rss' => $source->source_type === SourceType::Rss,
            ],
        ];
    }

    private function resolveMeta(?object $insights): string
    {
        if (! $insights || empty($insights->top_signals)) {
            return 'High signal discovery';
        }

        return $insights->top_signals[0]['label'] ?? 'Strong activity';
    }
}
