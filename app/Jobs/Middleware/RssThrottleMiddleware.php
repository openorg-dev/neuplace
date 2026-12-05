<?php

namespace App\Jobs\Middleware;

use Illuminate\Support\Facades\Redis;

class RssThrottleMiddleware
{
    /**
     * Process the queued job.
     *
     * @param  mixed  $job
     * @param  callable  $next
     * @return mixed
     */
    public function handle($job, $next)
    {
        // Max 10 RSS fetches per second to avoid excessive outbound requests
        Redis::throttle('rss-fetch')
            ->allow(10)
            ->every(1)
            ->then(function () use ($job, $next) {
                $next($job);
            }, function () use ($job) {
                // Release and retry after 5 seconds when at capacity
                $job->release(5);
            });
    }
}
