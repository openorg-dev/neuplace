<?php

namespace App\Livewire\Sources\Modals;

use App\Enums\SourceType;
use App\Events\Cache\SourcesChanged;
use App\Jobs\FetchFeedMetadataJob;
use App\Jobs\SyncRssFeedsJob;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\RssExtractionService;
use App\Services\SourceService;
use App\Traits\DispatchableNotifications;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

class Add extends Component
{
    use DispatchableNotifications, WithAuthorizationChecks;

    public string $newRssUrl = '';

    public string $newRssName = '';

    protected $listeners = [
        'ui.modal.closed' => 'onModalClosed',
    ];

    public function onModalClosed($name)
    {
        if ($name === 'add-rss-source') {
            $this->reset(['newRssUrl', 'newRssName']);
            $this->resetValidation();
        }
    }

    public function addRssSource(RssExtractionService $rssService, SourceService $sourceService): void
    {
        // Security: Rate limiting (max 5 source additions per minute)
        $rateLimitKey = 'rss.add:'.Auth::id();
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $this->addError('newRssUrl', 'Too many attempts. Please try again later.');

            return;
        }

        // Security: Per-user source cap
        $maxSources = config('integrations.rss.limits.max_sources_per_user', 100);
        $currentCount = UserSourceSetting::where('user_id', Auth::id())
            ->whereNull('deleted_at')
            ->whereHas('source', fn ($q) => $q->where('source_type', SourceType::Rss))
            ->count();

        if ($currentCount >= $maxSources) {
            $this->addError('newRssUrl', "You can add up to {$maxSources} RSS sources.");

            return;
        }

        RateLimiter::hit($rateLimitKey, 60);

        // 0. Cleanup input before validation
        $this->newRssUrl = trim($this->newRssUrl);

        $this->validate([
            'newRssUrl' => 'required|url:http,https|max:2048',
            'newRssName' => 'nullable|string|max:100',
        ]);

        try {
            // 1. URL Normalization
            $normalizedUrl = $rssService->normalizeUrl($this->newRssUrl);

            // 1.5. Synchronous Pre-flight Check
            // We test fetching metadata before committing to the DB to prevent broken sources
            try {
                $metadata = $rssService->getMetadataByUrl($normalizedUrl);
            } catch (\Exception $e) {
                // If the feed is inaccessible (e.g. 403, 404) or not valid XML, we stop here.
                Log::warning('[RSS] Pre-flight fetch failed while adding source', [
                    'url' => $normalizedUrl,
                    'error' => $e->getMessage(),
                ]);
                $this->addError('newRssUrl', 'Could not fetch RSS feed. Please check the URL or try again later.');

                return;
            }

            $parsed = parse_url($normalizedUrl);
            $domain = strtolower($parsed['host'] ?? '');

            // Clean domain for fallback name
            $cleanDomain = $domain;
            if (str_starts_with($cleanDomain, 'www.')) {
                $cleanDomain = substr($cleanDomain, 4);
            }

            // 2. Initial State Preparation
            $typedName = $this->newRssName ? strip_tags(trim($this->newRssName)) : null;
            $fallbackName = $typedName ?: $cleanDomain;

            // 3. Global Source Selection (Global Source Library logic)
            $source = Source::firstOrCreate(
                ['feed_url' => $normalizedUrl],
                [
                    'source_type' => SourceType::Rss,
                    'source_name' => $fallbackName,
                    'slug' => rtrim(Str::substr(Str::slug($fallbackName), 0, 250), '-').'-'.Str::random(4),
                    'primary_domain' => $cleanDomain,
                    'status_meta' => Source::STATUS_PENDING,
                ]
            );

            // 4. User-Source Link (Use withTrashed to avoid unique constraint violations with soft-deleted records)
            $existingSetting = UserSourceSetting::withTrashed()->where([
                'user_id' => Auth::id(),
                'source_id' => $source->id,
            ])->first();

            if ($existingSetting && $existingSetting->status === 'active' && ! $existingSetting->trashed()) {
                $this->addError('newRssUrl', 'You are already following this source.');

                return;
            }

            if ($existingSetting) {
                // Restore if trashed and ensure it's active
                $existingSetting->update([
                    'status' => 'active',
                    'deleted_at' => null,
                    'custom_name' => $existingSetting->custom_name ?: $typedName,
                    'custom_domain' => $existingSetting->custom_domain ?: $cleanDomain,
                ]);
            } else {
                UserSourceSetting::create([
                    'user_id' => Auth::id(),
                    'source_id' => $source->id,
                    'status' => 'active',
                    'is_favorite' => false,
                    // Only a name the user typed; otherwise the feed's own title shows once metadata arrives.
                    'custom_name' => $typedName,
                    'custom_domain' => $cleanDomain,
                ]);
            }

            SourcesChanged::dispatch(Auth::id());

            // 5. Async Enrichment & Sync
            // Only dispatch if not already successful or processing
            if ($source->status_meta !== Source::STATUS_SUCCESS) {
                FetchFeedMetadataJob::dispatch($source);
            }

            // Disabled on initial add to avoid pulling historical entries immediately.
            // SyncRssFeedsJob::dispatch($source);

            // UI Reset
            $this->newRssUrl = '';
            $this->newRssName = '';

            $this->dispatch('modal-close', name: 'add-rss-source');
            $this->notifyUser(
                type: 'source.add.started',
                message: 'RSS Source processing...',
                meta: ['name' => $source->display_name],
                dedupKey: "source.add.{$source->id}"
            );

            // Notify global listeners that data has changed
            $this->dispatch('business.list.status.changed');

        } catch (\Throwable $e) {
            Log::error('Failed to add RSS source: '.$e->getMessage());

            $this->dispatchFailed(
                message: 'Could not add the RSS source.',
                type: 'source.add',
                meta: [
                    'message' => $e->getMessage(),
                    'url' => $this->newRssUrl,
                    'error_code' => $e->getCode(),
                    'domain' => 'source',
                ]
            );
        }
    }

    public function render()
    {
        return view('livewire.sources.modals.add');
    }
}
