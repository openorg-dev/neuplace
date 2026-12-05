<?php

namespace App\Recon\Modules;

use App\Models\User;
use App\Recon\Contracts\ReconModule;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Services\Pulse\PulseDatasetBuilder;
use App\Services\Pulse\PulseEngine;

class PulseModule implements ReconModule
{
    public function __construct(
        private PulseEngine $engine,
        private PulseDatasetBuilder $builder,
    ) {}

    public function name(): string
    {
        return 'pulse';
    }

    public function version(): string
    {
        return 'v4.1';
    }

    public function isEnabled(): bool
    {
        return (bool) config('recon.modules.pulse.enabled', true);
    }

    public function run(User $user, ReconContext $context): ReconResult
    {
        // Use the prebuilt dataset from context if present, otherwise build it.
        $dataset = $context->pulseDataset ?? $this->builder->build($user);

        $insights = $this->engine->run($user, $dataset);

        return new ReconResult(
            module: $this->name(),
            signals: $insights->all(),
            resolvedAt: now()->toIso8601String(),
        );
    }
}
