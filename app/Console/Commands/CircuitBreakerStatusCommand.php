<?php

namespace App\Console\Commands;

use App\Services\CircuitBreakerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CircuitBreakerStatusCommand extends Command
{
    protected $signature = 'circuit-breaker:status';

    protected $description = 'Show all circuit breaker statuses';

    // Monitored services (additional circuits are discovered from Redis below)
    protected array $services = [
        'rss:youtube.com',
        'rss:reddit.com',
        'rss:substack.com',
        'gmail-api',
    ];

    public function handle(): void
    {
        // Scan Redis for any open circuits beyond the default list
        $discovered = collect(Redis::keys('cb:*:state'))
            ->map(fn ($key) => preg_replace('/^(laravel_database_)?cb:(.+):state$/', '$2', $key))
            ->filter()
            ->values();

        $allServices = collect($this->services)
            ->merge($discovered)
            ->unique()
            ->values();

        $rows = [];

        foreach ($allServices as $service) {
            $breaker = new CircuitBreakerService($service);
            $state = $breaker->isOpen() ? '<fg=red>OPEN</>' : '<fg=green>CLOSED</>';
            $count = $breaker->getConsecutiveFailures();

            $rows[] = [
                $service,
                $state,
                "{$count} / ".CircuitBreakerService::CONSECUTIVE_THRESHOLD,
            ];
        }

        $this->table(['Domain / Service', 'State', 'Consecutive Failures'], $rows);
    }
}
