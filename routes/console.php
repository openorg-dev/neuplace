<?php

use App\Console\Commands\PruneStaleYouTubeChannelsCommand;
use App\Jobs\SyncRssSourcesDispatchJob;
use App\Jobs\SyncYouTubeSubscriptionsDispatchJob;
use App\Services\Ce\CeUpdateService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('horizon:snapshot')->everyFiveMinutes();

// RSS Feed Synchronization
Schedule::job(new SyncRssSourcesDispatchJob, config('integrations.rss.sync.queue', 'rss-sync'))
    ->cron(config('integrations.rss.sync.schedule_cron', '*/30 * * * *'))
    ->name('rss.sync.dispatch')
    ->withoutOverlapping();

Schedule::command('queue:prune-failed --hours=168')
    ->daily()
    ->name('queue.prune-failed')
    ->withoutOverlapping();

// /Gmail default sycn operation
Schedule::command('integration:sync')
    ->cron(config('integrations.gmail.sync.schedule_cron', '*/5 * * * *'))
    ->name('integrations:sync')
    ->withoutOverlapping();

// YouTube Subscription Sync
Schedule::job(new SyncYouTubeSubscriptionsDispatchJob)
    ->cron(config('integrations.youtube.sync.schedule_cron', '0 0 * * *'))
    ->name('youtube.sync.dispatch')
    ->withoutOverlapping();

// YouTube API data cannot be kept unrefreshed beyond 30 days; runs after sync so refreshed channels are kept.
Schedule::command('youtube:prune-stale-channels')
    ->dailyAt(PruneStaleYouTubeChannelsCommand::RUNS_AT)
    ->name('youtube.prune-stale-channels')
    ->withoutOverlapping();

// Tagged cache writes add entries to per-tag Redis sorted sets that do not auto-expire; prune them periodically.
Schedule::command('cache:prune-stale-tags')
    ->hourly()
    ->name('cache.prune-stale-tags')
    ->withoutOverlapping();

Schedule::command('emails:dispatch-cleanup')
    ->dailyAt('03:00')
    ->name('emails:dispatch-cleanup')
    ->withoutOverlapping();

Schedule::command('trash:cleanup')
    ->dailyAt('04:00')
    ->name('trash.cleanup')
    ->withoutOverlapping();

Schedule::command('ce:check-version')
    ->dailyAt('04:30')
    ->name('ce.check-version')
    ->withoutOverlapping();

// Fresh install: fetch once an hour until the first manifest is cached.
Schedule::command('ce:check-version')
    ->hourly()
    ->name('ce.check-version-initial')
    ->when(fn (): bool => Cache::missing(CeUpdateService::CACHE_KEY))
    ->withoutOverlapping();
