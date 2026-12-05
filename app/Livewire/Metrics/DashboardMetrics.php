<?php

namespace App\Livewire\Metrics;

use App\Services\MetricsService;
use Livewire\Attributes\On;
use Livewire\Component;

class DashboardMetrics extends Component
{
    public array $metrics = [];

    public array $selectedMetrics = [
        'total_sources',
        'active_sources',
        'new_sources',
        'updates_received',
    ];

    protected MetricsService $metricsService;

    public function boot(): void
    {
        $this->metricsService = new MetricsService(auth()->id());
    }

    public function mount(): void
    {
        $this->loadMetrics();
    }

    public function loadMetrics(): void
    {
        $allMetrics = $this->metricsService->getAllMetrics();

        $this->metrics = collect($this->selectedMetrics)
            ->mapWithKeys(fn ($metric) => [$metric => $allMetrics[$metric] ?? []])
            ->toArray();
    }

    #[On('metrics-refreshed')]
    public function refreshMetrics(): void
    {
        $this->metricsService->clearCache();
        $this->loadMetrics();
    }

    public function render()
    {
        return view('livewire.metrics.dashboard-metrics');
    }
}
