<?php

namespace App\Recon\Modules;

use App\Models\User;
use App\Recon\Contracts\ReconModule;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Services\Presenters\SourceSpotlightPresenter;
use App\Services\SourceSpotlightService;

class SourceSpotlightModule implements ReconModule
{
    public function __construct(
        private SourceSpotlightService $service,
        private SourceSpotlightPresenter $presenter,
    ) {}

    public function name(): string
    {
        return 'source-spotlight';
    }

    public function version(): string
    {
        return 'v1.0';
    }

    public function isEnabled(): bool
    {
        return (bool) config('recon.modules.source-spotlight.enabled', false);
    }

    public function run(User $user, ReconContext $context): ReconResult
    {
        $limit = config('recon.modules.source-spotlight.limit', 12);

        $result = $this->service->getForUser($user->id, $limit);

        // Presenter runs here so Livewire receives a UI-ready array
        $signals = $this->presenter->present(
            $result['sources'] ?? collect(),
            $user
        );

        return new ReconResult(
            module: $this->name(),
            signals: $signals,
            resolvedAt: now()->toIso8601String(),
            meta: [
                'overflow_count' => $result['overflowCount'] ?? 0,
                'limit' => $limit,
            ],
        );
    }
}
