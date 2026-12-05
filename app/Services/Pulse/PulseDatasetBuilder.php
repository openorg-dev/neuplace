<?php

namespace App\Services\Pulse;

use App\Models\User;
use App\Services\Pulse\DTO\PulseDataset;

class PulseDatasetBuilder
{
    public function __construct(
        private EmailMetricsAggregator $aggregator,
        private PulseEventRepository $eventsRepo,
        private SourceLoader $sourceLoader,
    ) {}

    public function build(User $user): PulseDataset
    {
        $metrics = $this->aggregator->aggregate($user);
        $events = $this->eventsRepo->load($user);
        $sourceIds = $metrics['sources']->pluck('sourceId');
        $sourcesMeta = $this->sourceLoader->load($user, $sourceIds);

        return new PulseDataset(
            $metrics['sources'],
            $metrics['global'],
            $events,
            $sourcesMeta,
        );
    }
}
