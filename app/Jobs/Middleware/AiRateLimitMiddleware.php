<?php

namespace App\Jobs\Middleware;

use Illuminate\Support\Facades\Redis;

class AiRateLimitMiddleware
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
        // Max 30 AI requests per minute (provider quota protection)
        Redis::throttle('ai-api')
            ->allow(30)
            ->every(60)
            ->then(function () use ($job, $next) {
                $next($job);
            }, function () use ($job) {
                // Release and retry after 10 seconds when at capacity
                $job->release(10);
            });
    }
}
